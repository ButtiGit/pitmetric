<?php

use App\Models\Component;
use App\Models\ComponentTracker;
use App\Models\ComponentType;
use App\Models\EventTask;
use App\Models\MaintenanceSchedule;
use App\Models\MaintenanceWorkOrder;
use App\Models\RaceEvent;
use App\Models\UsageMetricType;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\OperationalAlertNotification;
use App\Services\OperationalNotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function alertEvent(User $owner, string $name, int $days): RaceEvent
{
    return RaceEvent::query()->forceCreate([
        'workspace_id' => $owner->workspaces()->firstOrFail()->id,
        'name' => $name,
        'start_date' => today()->addDays($days),
        'end_date' => today()->addDays($days + 1),
        'status' => 'planned',
        'created_by' => $owner->id,
    ]);
}

function alertEventTask(User $owner, RaceEvent $event, string $title, int $hours, string $status = 'todo'): EventTask
{
    return EventTask::query()->forceCreate([
        'workspace_id' => $event->workspace_id,
        'event_id' => $event->id,
        'title' => $title,
        'status' => $status,
        'due_at' => now()->addHours($hours),
        'created_by' => $owner->id,
    ]);
}

test('page visits do not generate alerts and the scheduled command isolates workspaces without authentication', function () {
    $first = User::factory()->withDatabaseAccess()->create();
    $second = User::factory()->withDatabaseAccess()->create();
    $firstEvent = alertEvent($first, 'First weekend', 3);
    $secondEvent = alertEvent($second, 'Second weekend', 10);
    alertEventTask($first, $firstEvent, 'First checklist', -2);
    alertEventTask($second, $secondEvent, 'Second checklist', 3);
    alertEventTask($second, $secondEvent, 'Too far away', 48);
    alertEventTask($second, $secondEvent, 'Already completed', -2, 'completed');

    $this->actingAs($first)->get(route('dashboard'))->assertOk();
    $this->get(route('control-center.index'))->assertOk();
    expect(DB::table('notifications')->count())->toBe(0);

    Auth::logout();
    expect(Auth::check())->toBeFalse();
    $this->artisan('pitmetric:generate-operational-alerts')
        ->expectsOutput('Operational alerts created: 3; workspaces processed: 2; failed: 0.')
        ->assertSuccessful();

    $firstAlerts = $first->notifications()->get();
    $secondAlerts = $second->notifications()->get();
    expect($firstAlerts)->toHaveCount(2)
        ->and($firstAlerts->pluck('data.workspace_id')->unique()->all())->toBe([$firstEvent->workspace_id])
        ->and($firstAlerts->pluck('data.message')->implode(' '))->toContain('First checklist')->not->toContain('Second checklist')
        ->and($firstAlerts->pluck('data.severity')->all())->toContain('critical', 'info')
        ->and($secondAlerts)->toHaveCount(1)
        ->and($secondAlerts->first()->data['workspace_id'])->toBe($secondEvent->workspace_id)
        ->and($secondAlerts->first()->data['message'])->toBe('Second weekend · Second checklist');

    $this->artisan('pitmetric:generate-operational-alerts')
        ->expectsOutput('Operational alerts created: 0; workspaces processed: 2; failed: 0.')
        ->assertSuccessful();
    expect(DB::table('notifications')->count())->toBe(3);
});

test('explicit workspace generation ignores the authenticated workspace and only notifies active recipients', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $other = User::factory()->withDatabaseAccess()->create();
    $activeMember = User::factory()->create();
    $suspendedMember = User::factory()->create();
    $workspace = $owner->workspaces()->firstOrFail();
    foreach ([$activeMember->id => 'active', $suspendedMember->id => 'suspended'] as $memberId => $status) {
        $workspace->users()->attach($memberId, ['role' => 'mechanic_engineer', 'status' => $status, 'joined_at' => now()]);
    }

    $this->actingAs($owner);
    $type = ComponentType::create(['name' => 'Alert engine']);
    $component = Component::create(['component_type_id' => $type->id, 'name' => 'Alert engine', 'status' => 'active']);
    $tracker = ComponentTracker::create([
        'component_id' => $component->id,
        'usage_metric_type_id' => UsageMetricType::query()->where('key', 'runtime')->firstOrFail()->id,
        'is_active' => true,
    ]);
    $schedule = MaintenanceSchedule::create([
        'component_tracker_id' => $tracker->id,
        'name' => 'Inspections',
        'interval_value' => 1000,
        'is_active' => true,
    ]);
    foreach ([
        ['title' => 'Assigned inspection', 'assigned_to' => $activeMember->id, 'due_at' => now()->addHours(12)],
        ['title' => 'Suspended assignee fallback', 'assigned_to' => $suspendedMember->id, 'due_at' => now()->subHour()],
        ['title' => 'Future inspection', 'assigned_to' => null, 'due_at' => now()->addHours(72)],
    ] as $order) {
        MaintenanceWorkOrder::create($order + [
            'maintenance_schedule_id' => $schedule->id,
            'created_by' => $owner->id,
        ]);
    }

    $event = alertEvent($other, 'Other weekend', 1);
    alertEventTask($other, $event, 'Other task', 2);
    $this->actingAs($other);

    expect(app(OperationalNotificationService::class)->generate($workspace))->toBe(3)
        ->and($owner->notifications()->get()->pluck('data.message')->all())->toBe(['Suspended assignee fallback'])
        ->and($activeMember->notifications()->get()->pluck('data.message')->all())->toContain('Assigned inspection', 'Suspended assignee fallback')
        ->and($suspendedMember->notifications()->count())->toBe(0)
        ->and($other->notifications()->count())->toBe(0);
});

test('old and read alerts stay deduplicated and recent alerts from another workspace cannot hide them', function () {
    $owner = User::factory()->withDatabaseAccess()->create();
    $workspace = $owner->workspaces()->firstOrFail();
    $event = alertEvent($owner, 'Local weekend', 1);
    $other = Workspace::factory()->create();
    $owner->workspaces()->attach($other, ['role' => 'owner', 'status' => 'active', 'joined_at' => now()]);
    $service = app(OperationalNotificationService::class);
    $this->actingAs($owner);

    // An identical key belonging to another workspace must not suppress the real alert.
    $key = 'event-start:'.$event->id.':'.$event->start_date->toDateString();
    $owner->notify(new OperationalAlertNotification(['workspace_id' => $other->id, 'alert_key' => $key, 'title' => 'Other workspace alert']));
    expect($service->generate($workspace))->toBe(1);
    $local = $owner->notifications()->where('data->workspace_id', $workspace->id)->sole();
    $local->markAsRead();
    $local->forceFill(['created_at' => now()->subDay()])->save();

    $rows = [];
    for ($i = 0; $i < 251; $i++) {
        $rows[] = [
            'id' => (string) Str::uuid(),
            'type' => OperationalAlertNotification::class,
            'notifiable_type' => $owner->getMorphClass(),
            'notifiable_id' => $owner->id,
            'data' => json_encode(['workspace_id' => $other->id, 'alert_key' => 'other:'.$i, 'title' => 'Other workspace alert'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    foreach (array_chunk($rows, 50) as $chunk) {
        DB::table('notifications')->insert($chunk);
    }

    expect($service->generate($workspace))->toBe(0);
    $this->get(route('control-center.index'))
        ->assertOk()
        ->assertViewHas('notifications', fn ($alerts) => $alerts->count() === 1 && $alerts->first()->id === $local->id)
        ->assertDontSee('Other workspace alert');

    $local->forceFill(['read_at' => null])->save();
    $this->post(route('control-center.notifications.read-all'))->assertRedirect();
    expect($local->fresh()->read_at)->not->toBeNull()
        ->and($owner->unreadNotifications()->where('data->workspace_id', $other->id)->count())->toBe(252);
});

test('operational alerts are scheduled every five minutes with overlap protection', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'pitmetric:generate-operational-alerts'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

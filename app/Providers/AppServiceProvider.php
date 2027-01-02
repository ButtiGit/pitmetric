<?php

namespace App\Providers;

use App\Models\Championship;
use App\Models\Circuit;
use App\Models\Component;
use App\Models\ComponentInstallation;
use App\Models\ComponentType;
use App\Models\Configuration;
use App\Models\ContractParticipation;
use App\Models\Document;
use App\Models\Driver;
use App\Models\EventEntry;
use App\Models\EventNote;
use App\Models\EventTask;
use App\Models\Expense;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceSchedule;
use App\Models\MaintenanceWorkOrder;
use App\Models\MobileAccessToken;
use App\Models\RaceEvent;
use App\Models\SeasonContract;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\UsageBatch;
use App\Models\User;
use App\Models\Vehicle;
use App\Policies\WorkspaceOwnedPolicy;
use App\Services\AccountLoginHistoryService;
use App\Services\LoginSecurityService;
use App\Services\TrackCaptureContextService;
use App\Services\WorkspaceContext;
use App\Services\WorkspaceListFilters;
use App\Services\WorkspaceListPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Pulse\Entry;
use Laravel\Pulse\Livewire\Card;
use Laravel\Pulse\Livewire\PeriodSelector;
use Laravel\Pulse\Pulse;
use Laravel\Pulse\Value;
use Livewire\Component as LivewireComponent;
use Livewire\LivewireManager;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(WorkspaceContext::class, fn (): WorkspaceContext => new WorkspaceContext);
    }

    public function boot(): void
    {
        $this->configureDefaults();

        ViewFacade::composer('components.pitmetric.list-filters', function (View $view): void {
            $user = request()->user();
            $name = request()->route()?->getName();
            $list = match ($name) {
                'demo.garage' => 'garage.index',
                'demo.components' => 'components.index',
                'demo.configurations' => 'configurations.index',
                'demo.sessions' => 'sessions.index',
                'demo.expenses' => 'expenses.index',
                default => $name,
            };
            $preferences = app(WorkspaceListPreferences::class);
            if (! $user instanceof User || ! is_string($list) || ! in_array($list, WorkspaceListFilters::LISTS, true) || ! $preferences->ready()) {
                return;
            }

            $view->with('presetsReady', true);
            $view->with('savedPresets', $preferences->forList($user, $list));
        });

        foreach ([
            SeasonContract::class,
            ContractParticipation::class,
            Championship::class,
            Circuit::class,
            Component::class,
            ComponentInstallation::class,
            ComponentType::class,
            Configuration::class,
            Document::class,
            Driver::class,
            EventEntry::class,
            EventNote::class,
            EventTask::class,
            Expense::class,
            MaintenanceRecord::class,
            MaintenanceSchedule::class,
            MaintenanceWorkOrder::class,
            RaceEvent::class,
            Session::class,
            TechnicalSetup::class,
            UsageBatch::class,
        ] as $model) {
            Gate::policy($model, WorkspaceOwnedPolicy::class);
        }

        foreach ([Driver::class, Vehicle::class, Configuration::class, TechnicalSetup::class, Component::class] as $model) {
            $model::created(function (Model $created): void {
                app(TrackCaptureContextService::class)->modelCreated($created);
            });
        }

        Event::listen(TwoFactorAuthenticationConfirmed::class, function (TwoFactorAuthenticationConfirmed $event): void {
            MobileAccessToken::query()->where('user_id', $event->user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });

        Gate::define('manage-updates', fn (User $user): bool => $this->isUpdateEditor($user));
        Gate::define('manage-backups', fn (User $user): bool => $this->isUpdateEditor($user)
            && in_array(strtolower($user->email), (array) config('pitmetric.backup_admin_emails', []), true)
            && filled($user->two_factor_secret) && $user->two_factor_confirmed_at !== null);
        $this->app->booted(function (): void {
            Gate::define('viewPulse', fn (User $user): bool => $user->hasVerifiedEmail() && $user->can('manage-backups'));

            // Reauthorize the component itself, even when Livewire has cached
            // the original route middleware or the snapshot was opened earlier.
            $authorizePulseComponent = function (LivewireComponent $component): void {
                if (! $component instanceof Card && ! $component instanceof PeriodSelector) {
                    return;
                }

                Gate::authorize('viewPulse');

                $confirmedAt = request()->hasSession() ? request()->session()->get('auth.password_confirmed_at') : null;
                $now = (int) now()->timestamp;

                abort_unless(is_int($confirmedAt) && $confirmedAt <= $now
                    && $now - $confirmedAt <= (int) config('auth.password_timeout', 10800), 423, 'Password confirmation required.');
            };

            $livewire = app(LivewireManager::class);
            $livewire->listen('mount', $authorizePulseComponent);
            $livewire->listen('hydrate', $authorizePulseComponent);

            app(Pulse::class)->filter(fn (Entry|Value $entry): bool => in_array($entry->type, [
                'cpu', 'memory', 'system', 'queued', 'processing', 'processed', 'released', 'failed',
                'slow_job', 'slow_query', 'slow_request',
            ], true));
        });

        Gate::define('calendar-manage', fn (User $user): bool => $user->hasDatabaseAccess() || $this->isUpdateEditor($user));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->recordSuccessfulLogin();

                if ($event->guard === 'web') {
                    app(AccountLoginHistoryService::class)->record($event->user, request());
                    app(LoginSecurityService::class)->notifyIfUnrecognized($event->user, request());
                }
            }
        });

        Gate::define('team-view', function (User $user): bool {
            return app(WorkspaceContext::class)->role($user) !== null;
        });

        Gate::define('team-write', function (User $user): bool {
            return app(WorkspaceContext::class)->canWrite($user);
        });

        Gate::define('team-manage', function (User $user): bool {
            return app(WorkspaceContext::class)->canManage($user);
        });

        Gate::define('team-own', function (User $user): bool {
            return app(WorkspaceContext::class)->isOwner($user);
        });
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    private function isUpdateEditor(User $user): bool
    {
        $editors = config('pitmetric.update_editor_emails', []);

        return $user->hasVerifiedEmail()
            && is_array($editors)
            && in_array(strtolower($user->email), $editors, true);
    }
}

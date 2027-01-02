<?php

use App\Models\Expense;
use App\Models\GalleryAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

test('unverified email cannot gain editor or mobile cloud access even when listed as an editor', function () {
    config(['pitmetric.update_editor_emails' => ['reserved-editor@example.test']]);

    $response = $this->postJson('/api/mobile/register', [
        'name' => 'Unverified registration',
        'email' => 'reserved-editor@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'database_access_enabled' => true,
        'role' => 'admin',
        'email_verified_at' => now()->toDateTimeString(),
    ])->assertCreated()
        ->assertJsonPath('session.cloudEnabled', false)
        ->assertJsonPath('session.canWrite', false);
    $user = User::query()->where('email', 'reserved-editor@example.test')->sole();
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->hasDatabaseAccess())->toBeFalse()
        ->and(Gate::forUser($user)->allows('manage-updates'))->toBeFalse()
        ->and($user->workspaces()->count())->toBe(0);
    $this->withToken($response->json('token'))->getJson('/api/mobile/bootstrap')->assertForbidden();
    $this->postJson('/api/mobile/gallery', ['client_id' => fake()->uuid(), 'title' => 'Denied'])->assertForbidden();
    $this->postJson('/api/mobile/sync', ['client_id' => fake()->uuid(), 'operation' => 'vehicle.create', 'payload' => ['name' => 'Denied']])->assertForbidden();

    $user->forceFill(['database_access_enabled' => true])->save();
    $this->getJson('/api/mobile/bootstrap')->assertForbidden();
    expect($user->workspaces()->count())->toBe(0);
    $user->markEmailAsVerified();
    expect(Gate::forUser($user)->allows('manage-updates'))->toBeTrue();
});

test('web signup does not grant admin access and names cannot contain markup', function () {
    $payload = ['email' => 'standard@example.test', 'password' => 'password', 'password_confirmation' => 'password'];
    $this->postJson(route('register.store'), [...$payload, 'name' => '<script>alert(1)</script>'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/mobile/register', [...$payload, 'name' => '<img src=x>'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');

    $this->post(route('register.store'), [
        ...$payload, 'name' => 'Normal name', 'role' => 'admin', 'database_access_enabled' => true,
        'email_verified_at' => now()->toDateTimeString(),
    ])->assertRedirect();
    $user = User::query()->where('email', $payload['email'])->sole();
    expect($user->hasDatabaseAccess())->toBeFalse()->and($user->hasVerifiedEmail())->toBeFalse();
    $user->markEmailAsVerified();
    $this->actingAs($user)->get(route('studio.site.index'))->assertForbidden();
    $this->get('/admin')->assertNotFound();
});

test('mobile password guessing is bounded by account even across changing IP addresses', function () {
    $user = User::factory()->create(['password' => 'password']);
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
            ->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertUnprocessable();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
        ->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests()->assertHeader('Retry-After');
    $this->travel(61)->seconds();
    $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
});

test('expense amounts and workspace ownership are validated server-side', function () {
    $member = User::factory()->withDatabaseAccess()->create();
    $other = User::factory()->withDatabaseAccess()->create();
    $team = $member->workspaces()->firstOrFail();
    $payload = ['description' => 'Engine oil', 'category' => 'track', 'occurred_at' => today()->toDateString()];
    $this->actingAs($member)->post(route('team.switch', $team))->assertRedirect();
    $this->postJson(route('expenses.store'), [...$payload, 'amount' => -1])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->post(route('expenses.store'), [
        ...$payload, 'amount' => 12.50, 'amount_cents' => 1,
        'workspace_id' => $other->workspaces()->firstOrFail()->id, 'created_by' => $other->id,
    ])->assertRedirect(route('expenses.index'));
    $expense = Expense::query()->sole();
    expect($expense->amount_cents)->toBe(1250)
        ->and($expense->workspace_id)->toBe($team->id)
        ->and($expense->created_by)->toBe($member->id);
});

test('non-image content with an image extension is not accepted as a photo', function () {
    Storage::fake('local');
    $user = User::factory()->withDatabaseAccess()->create();
    $token = $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('token');
    $path = tempnam(sys_get_temp_dir(), 'pm-upload-');
    file_put_contents($path, '<script>not a photo</script>');

    try {
        $this->withToken($token)->post('/api/mobile/gallery', [
            'client_id' => fake()->uuid(), 'title' => 'Invalid photo',
            'photo' => new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');
    } finally {
        unlink($path);
    }
    expect(GalleryAsset::query()->count())->toBe(0);
});

<?php

use App\Models\User;
use App\Services\StudioBackupExchange;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->exchange = sys_get_temp_dir().'/pitmetric-archive-'.Str::random(16);
    mkdir($this->exchange, 0700);
    config()->set('pitmetric.backup_exchange', $this->exchange);
    config()->set('pitmetric.update_editor_emails', ['backup@pitmetric.test', 'editor@pitmetric.test']);
    config()->set('pitmetric.backup_admin_emails', ['backup@pitmetric.test']);
});

afterEach(function () {
    File::deleteDirectory($this->exchange);
});

test('backup portal is restricted independently of editors and requires confirmed MFA and password', function () {
    $this->get(route('studio.backups.index'))->assertRedirect(route('login'));
    $editor = User::factory()->withTwoFactor()->create(['email' => 'editor@pitmetric.test']);
    $this->actingAs($editor)->get(route('studio.backups.index'))->assertForbidden();
    $this->post(route('studio.backups.store'))->assertForbidden();
    $admin = User::factory()->create(['email' => 'backup@pitmetric.test']);
    $this->actingAs($admin)->get(route('studio.backups.index'))->assertForbidden();
    $admin->forceFill(['two_factor_secret' => encrypt('fixture'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin)->get(route('studio.backups.index'))->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('studio.backups.index'))->assertOk()->assertSee(__('backups.title'));
    $this->post(route('studio.backups.store'))->assertRedirect(route('studio.backups.index'));
    $job = json_decode(file_get_contents($this->exchange.'/request.json'), true);
    expect($job['operation'])->toBe('backup')->and($job['actor'])->toBe($admin->id);
    $this->post(route('studio.backups.store'))->assertConflict();
});

test('only verified worker catalog snapshots can be exported and only registered archives downloaded', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'backup@pitmetric.test']);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
    $snapshot = str_repeat('a', 64);
    $id = str_repeat('b', 32);
    $this->post(route('studio.backups.export', $snapshot))->assertNotFound();
    file_put_contents($this->exchange.'/catalog.json', json_encode(['updated_at' => time(), 'snapshots' => [['id' => $snapshot, 'time' => now()->toIso8601String()]]]));
    $this->post(route('studio.backups.export', $snapshot))->assertRedirect(route('studio.backups.index'));
    file_put_contents($this->exchange.'/archive-'.$id.'.tar', 'encrypted fixture');
    $this->get(route('studio.backups.download', $id))->assertNotFound();
    file_put_contents($this->exchange.'/archive-'.$id.'.json', json_encode(['id' => $id, 'size' => strlen('encrypted fixture'), 'time' => now()->toIso8601String(), 'created_at' => time(), 'origin' => 'export']));
    $this->get(route('studio.backups.download', $id))->assertOk()->assertDownload('pitmetric-backup-'.$id.'.tar')->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/studio/backups/archives/invalid')->assertNotFound();
});

test('uploads are bounded, sequential and queued only after the final byte', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'backup@pitmetric.test']);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
    $this->postJson(route('studio.backups.upload'), ['total' => 2147483649])->assertUnprocessable();
    $response = $this->postJson(route('studio.backups.upload'), ['total' => 6])->assertCreated();
    $id = $response->json('id');
    $this->postJson(route('studio.backups.chunk', $id), ['offset' => 1, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'abc')])->assertConflict();
    $this->postJson(route('studio.backups.chunk', $id), ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'abc')])->assertOk()->assertJson(['offset' => 3, 'complete' => false]);
    $this->postJson(route('studio.backups.chunk', $id), ['offset' => 3, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'def')])->assertOk()->assertJson(['offset' => 6, 'complete' => true]);
    expect(file_get_contents($this->exchange.'/incoming-'.$id.'.tar'))->toBe('abcdef');
    expect(json_decode(file_get_contents($this->exchange.'/request.json'), true)['state'])->toBe('queued');
    $this->get(route('studio.backups.download', $id))->assertNotFound();
});

test('backup portal distinguishes unsafe permissions and missing storage without queuing a job', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'backup@pitmetric.test']);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
    chmod($this->exchange, 0777);
    $this->get(route('studio.backups.index'))->assertOk()->assertSee(__('backups.storage.permissions'));
    $this->post(route('studio.backups.store'))->assertServiceUnavailable();
    expect(file_exists($this->exchange.'/request.json'))->toBeFalse();

    chmod($this->exchange, 0700);
    $this->get(route('studio.backups.index'))->assertOk()->assertDontSee(__('backups.storage.permissions'));
    config()->set('pitmetric.backup_exchange', $this->exchange.'/missing');
    $this->get(route('studio.backups.index'))->assertOk()->assertSee(__('backups.storage.missing'));
    $this->post(route('studio.backups.store'))->assertServiceUnavailable();
});

test('backup health checks the runner freshness and age of complete snapshots without disclosing metadata', function () {
    $backup = app(StudioBackupExchange::class);
    expect($backup->health()[0])->toBe('warning');
    $id = str_repeat('a', 64);
    $catalog = fn (int $updated, string $time): int|false => file_put_contents($this->exchange.'/catalog.json', json_encode([
        'updated_at' => $updated, 'snapshots' => [['id' => $id, 'time' => $time]],
    ]));

    $catalog(time() - 601, now()->toIso8601String());
    expect($backup->health()[0])->toBe('warning');
    $catalog(time(), now()->subHours(27)->toIso8601String());
    expect($backup->health()[0])->toBe('warning');
    $catalog(time(), now()->toIso8601String());
    expect($backup->health()[0])->toBe('ok')
        ->and($backup->health()[1])->not->toContain($id)
        ->and($backup->health()[1])->not->toContain($this->exchange);

    chmod($this->exchange, 0777);
    expect($backup->health()[0])->toBe('error');
});

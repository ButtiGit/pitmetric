<?php

use App\Http\Controllers\CalendarEntryController;
use App\Http\Controllers\ChampionshipController;
use App\Http\Controllers\ChampionshipImportController;
use App\Http\Controllers\CircuitController;
use App\Http\Controllers\ComponentController;
use App\Http\Controllers\ComponentInstallationController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoManagerController;
use App\Http\Controllers\DriverCockpitController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\F1LiveController;
use App\Http\Controllers\IntelligenceController;
use App\Http\Controllers\LegacyPublicRedirectController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\NewsletterPreferencesController;
use App\Http\Controllers\PrintDocumentController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\PublicUpdateController;
use App\Http\Controllers\RaceEventController;
use App\Http\Controllers\RaceEventOperationsController;
use App\Http\Controllers\SeasonContractController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SiteAppDownloadController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StudioBackupController;
use App\Http\Controllers\StudioErpController;
use App\Http\Controllers\StudioMailboxController;
use App\Http\Controllers\StudioSiteManagementController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamTaskController;
use App\Http\Controllers\TechnicalSetupController;
use App\Http\Controllers\TelemetryController;
use App\Http\Controllers\TimingController;
use App\Http\Controllers\UpdateStudioController;
use App\Http\Controllers\UserStudioController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\WorkspaceListPreferenceController;
use App\Http\Controllers\WorkspaceSearchController;
use App\Http\Middleware\AcknowledgeWorkspaceDraft;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('{locale}')
    ->where(['locale' => 'en|it'])
    ->name('localized.')
    ->group(function () {
        Route::view('/', 'public.home')->name('home');
        Route::view('/about', 'public.about')->name('about');
        Route::view('/app', 'public.app')->name('app');
        Route::view('/cookies', 'public.cookies')->name('cookies');
        Route::get('/updates', [PublicUpdateController::class, 'index'])->name('updates.index');
        Route::get('/updates/{update:slug}', [PublicUpdateController::class, 'show'])->name('updates.show');
    });

Route::get('/', [LegacyPublicRedirectController::class, 'home'])->name('home');
Route::get('/about', [LegacyPublicRedirectController::class, 'about'])->name('about');
Route::get('/app', [LegacyPublicRedirectController::class, 'app'])->name('app');
Route::get('/cookies', [LegacyPublicRedirectController::class, 'cookies'])->name('cookies');
Route::get('/updates', [LegacyPublicRedirectController::class, 'updates'])->name('updates.index');
Route::get('/updates/{update:slug}', [LegacyPublicRedirectController::class, 'show'])->name('updates.show');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/app/download/android', [SiteAppDownloadController::class, 'android'])->middleware('throttle:60,1')->name('app.download.android');
Route::get('/app/open/pwa', [SiteAppDownloadController::class, 'pwa'])->middleware('throttle:60,1')->name('app.open.pwa');
Route::get('/formula-lab', fn () => response()
    ->view('formula-lab')
    ->header('X-Robots-Tag', 'noindex, nofollow, noarchive'))
    ->name('formula-lab');
Route::get('/game_dev', fn () => response()
    ->view('game-dev')
    ->header('X-Robots-Tag', 'noindex, nofollow'))
    ->name('game-dev');
Route::get('/demo', [DemoManagerController::class, 'index'])->name('demo.public');
Route::get('/demo/manager/{section}', [DemoManagerController::class, 'show'])
    ->whereIn('section', ['events', 'sessions', 'circuits', 'garage', 'components', 'configurations', 'setups', 'maintenance', 'timing', 'telemetry', 'insights', 'expenses', 'team'])
    ->name('demo.manager');
Route::get('/updates/{update:slug}/media', [PublicUpdateController::class, 'media'])->name('updates.media');
Route::get('/newsletter/unsubscribe/{user}', [NewsletterPreferencesController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('newsletter.unsubscribe');

Route::post('/locale', function (Request $request) {
    $validated = $request->validate([
        'locale' => ['required', 'in:en,it'],
        'redirect' => ['nullable', 'string'],
    ]);

    $redirect = $validated['redirect'] ?? null;
    $response = back();

    if (is_string($redirect)) {
        $decodedRedirect = rawurldecode($redirect);
        $isLocalRedirect = str_starts_with($decodedRedirect, '/')
            && ! str_starts_with($decodedRedirect, '//')
            && ! str_contains($decodedRedirect, '\\')
            && preg_match('/[\x00-\x1F\x7F]/', $decodedRedirect) !== 1;

        if ($isLocalRedirect) {
            $response = redirect($redirect);
        }
    }

    return $response->withCookie(cookie(
        'pitmetric_locale',
        $validated['locale'],
        60 * 24 * 365,
        '/',
        null,
        $request->isSecure(),
        false,
        false,
        'lax',
    ));
})->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('/calendar', [CalendarEntryController::class, 'index'])->name('calendar.index');
    Route::post('/calendar', [CalendarEntryController::class, 'store'])->name('calendar.store');
    Route::put('/calendar/{calendarEntry}', [CalendarEntryController::class, 'update'])->name('calendar.update');
    Route::delete('/calendar/{calendarEntry}', [CalendarEntryController::class, 'destroy'])->name('calendar.destroy');

    Route::get('/events', [RaceEventController::class, 'index'])->name('events.index');
    Route::get('/garage', [VehicleController::class, 'index'])->name('garage.index');
    Route::get('/components', [ComponentController::class, 'index'])->name('components.index');
    Route::get('/configurations', [ConfigurationController::class, 'index'])->name('configurations.index');
    Route::get('/setups', [TechnicalSetupController::class, 'index'])->name('setups.index');
    Route::get('/circuits', [CircuitController::class, 'index'])->name('circuits.index');
    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');

    // Backwards-compatible beta aliases. The manager navigation now uses the canonical
    // *.index names; older links remain functional until all beta clients have rolled forward.
    Route::get('/demo/garage', [VehicleController::class, 'index'])->name('demo.garage');
    Route::get('/demo/components', [ComponentController::class, 'index'])->name('demo.components');
    Route::get('/demo/configurations', [ConfigurationController::class, 'index'])->name('demo.configurations');
    Route::get('/demo/circuits', [CircuitController::class, 'index'])->name('demo.circuits');
    Route::get('/demo/sessions', [SessionController::class, 'index'])->name('demo.sessions');
    Route::get('/demo/maintenance', [MaintenanceController::class, 'index'])->name('demo.maintenance');
    Route::get('/demo/expenses', [ExpenseController::class, 'index'])->name('demo.expenses');

    Route::get('/team/invitations/{teamInvitation}/accept', [TeamController::class, 'accept'])
        ->middleware('signed')
        ->name('team.invitations.accept');

    Route::middleware('database.access')->group(function () {
        Route::middleware(['can:team-view', 'throttle:30,1,list-preferences'])->group(function () {
            Route::post('/workspace/list-preferences/{list}', [WorkspaceListPreferenceController::class, 'store'])->name('workspace.list-preferences.store');
            Route::delete('/workspace/list-preferences/{list}/{preset}', [WorkspaceListPreferenceController::class, 'destroy'])->whereUuid('preset')->name('workspace.list-preferences.destroy');
        });
        Route::get('/workspace/search', WorkspaceSearchController::class)->middleware('throttle:60,1,workspace-search')->name('workspace.search');
        Route::get('/print/vehicles/{vehicle}', [PrintDocumentController::class, 'vehicle'])->name('prints.vehicle');
        Route::get('/print/open-work', [PrintDocumentController::class, 'worklist'])->name('prints.worklist');
        Route::get('/print/events/{raceEvent}/weekend', [PrintDocumentController::class, 'weekend'])->name('prints.weekend');
        Route::get('/print/contracts/{seasonContract}', [PrintDocumentController::class, 'contract'])->name('prints.contract');
        Route::get('/print/maintenance', [PrintDocumentController::class, 'maintenance'])->name('prints.maintenance');
        Route::get('/print/entries/{eventEntry}/checklist', [PrintDocumentController::class, 'checklist'])->name('prints.checklist');
        Route::get('/print/setups/{technicalSetup}', [PrintDocumentController::class, 'setup'])->name('prints.setup');
        Route::get('/print/sessions/{session}', [PrintDocumentController::class, 'session'])->name('prints.session');
        Route::get('/print/sessions/{session}/tyres', [PrintDocumentController::class, 'tyres'])->name('prints.tyres');
        Route::get('/tasks', [TeamTaskController::class, 'index'])->name('tasks.index');
        Route::get('/drivers/cockpit', DriverCockpitController::class)->name('drivers.cockpit');
        Route::get('/contracts', [SeasonContractController::class, 'index'])->name('contracts.index');
        Route::get('/contracts/availability', [SeasonContractController::class, 'availability'])->middleware(['can:team-write', 'throttle:60,1,contract-availability'])->name('contracts.availability');
        Route::get('/contracts/{seasonContract}', [SeasonContractController::class, 'show'])->name('contracts.show');
        Route::get('/championships', [ChampionshipController::class, 'index'])->name('championships.index');
        Route::get('/championships/{championship}', [ChampionshipController::class, 'show'])->name('championships.show');
        Route::get('/team', [TeamController::class, 'index'])->name('team.index');
        Route::post('/team', [TeamController::class, 'store'])->name('team.store');
        Route::put('/team', [TeamController::class, 'update'])->name('team.update');
        Route::post('/team/switch/{workspace}', [TeamController::class, 'switch'])->name('team.switch');
        Route::post('/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:10,1,team-invite')->name('team.invitations.store');
        Route::delete('/team/invitations/{teamInvitation}', [TeamController::class, 'revokeInvitation'])
            ->middleware('throttle:30,1,team-invite-revoke')
            ->name('team.invitations.destroy');
        Route::patch('/team/members/{member}', [TeamController::class, 'updateMember'])->middleware('throttle:30,1,team-members')->name('team.members.update');

        Route::get('/timing', [TimingController::class, 'index'])->name('timing.index');
        Route::get('/telemetry', [TelemetryController::class, 'index'])->name('telemetry.index');

        Route::get('/insights', [IntelligenceController::class, 'index'])->name('insights.index');
        Route::get('/insights/events/{raceEvent}', [IntelligenceController::class, 'weekendReport'])
            ->name('insights.events.report');
        Route::get('/insights/events/{raceEvent}/csv', [IntelligenceController::class, 'weekendReportCsv'])
            ->name('insights.events.report.csv');

        Route::get('/events/{raceEvent}', [RaceEventController::class, 'show'])->name('events.show');

        Route::middleware(['can:team-write', AcknowledgeWorkspaceDraft::class])->group(function () {
            Route::post('/tasks', [TeamTaskController::class, 'store'])->name('tasks.store');
            Route::post('/tasks/{eventTask}/duplicate', [TeamTaskController::class, 'duplicate'])->name('tasks.duplicate');
            Route::put('/tasks/{eventTask}', [TeamTaskController::class, 'update'])->name('tasks.update');
            Route::patch('/tasks/{eventTask}/status', [TeamTaskController::class, 'status'])->name('tasks.status');
            Route::post('/timing/laps', [TimingController::class, 'storeLap'])->name('timing.laps.store');
            Route::post('/contracts', [SeasonContractController::class, 'store'])->name('contracts.store');
            Route::put('/contracts/{seasonContract}', [SeasonContractController::class, 'update'])->name('contracts.update');
            Route::post('/contracts/{seasonContract}/extensions', [SeasonContractController::class, 'extend'])->name('contracts.extend');
            Route::post('/contracts/{seasonContract}/participations', [SeasonContractController::class, 'attachFromContract'])->name('contracts.participations.store');
            Route::post('/entries/{eventEntry}/contract', [SeasonContractController::class, 'attach'])->name('contracts.attach');
            Route::patch('/contract-participations/{contractParticipation}', [SeasonContractController::class, 'change'])->name('contracts.participations.update');
            Route::post('/championships', [ChampionshipController::class, 'store'])->name('championships.store');
            Route::put('/championships/{championship}', [ChampionshipController::class, 'update'])->name('championships.update');
            Route::delete('/championships/{championship}', [ChampionshipController::class, 'archive'])->name('championships.archive');
            Route::patch('/championships/{championship}/restore', [ChampionshipController::class, 'restore'])->withTrashed()->name('championships.restore');
            Route::put('/championships/{championship}/scoring', [ChampionshipController::class, 'scoring'])->name('championships.scoring');
            Route::post('/championships/{championship}/rounds', [ChampionshipController::class, 'round'])->name('championships.rounds.store');
            Route::put('/championships/{championship}/rounds/{round}', [ChampionshipController::class, 'round'])->whereNumber('round')->name('championships.rounds.update');
            Route::delete('/championships/{championship}/rounds/{round}', [ChampionshipController::class, 'archiveRound'])->whereNumber('round')->name('championships.rounds.archive');
            Route::post('/championships/{championship}/participants', [ChampionshipController::class, 'participant'])->name('championships.participants.store');
            Route::put('/championships/{championship}/participants/{participant}', [ChampionshipController::class, 'updateParticipant'])->whereNumber('participant')->name('championships.participants.update');
            Route::post('/championships/{championship}/rounds/{round}/results', [ChampionshipController::class, 'result'])->whereNumber('round')->name('championships.results.store');
            Route::delete('/championships/{championship}/rounds/{round}/results/{result}', [ChampionshipController::class, 'removeResult'])->whereNumber(['round', 'result'])->name('championships.results.remove');
            Route::post('/championships/{championship}/imports/upload', [ChampionshipImportController::class, 'upload'])->middleware('throttle:10,1,championship-import-upload')->name('championships.imports.upload');
            Route::post('/championships/{championship}/imports/preview', [ChampionshipImportController::class, 'preview'])->middleware('throttle:30,1,championship-import-preview')->name('championships.imports.preview');
            Route::post('/championships/{championship}/imports/confirm', [ChampionshipImportController::class, 'confirm'])->middleware('throttle:10,1,championship-import-confirm')->name('championships.imports.confirm');

            Route::delete('/circuits/{circuit}', [CircuitController::class, 'destroy'])->name('circuits.destroy');
            Route::patch('/circuits/{circuit}/restore', [CircuitController::class, 'restore'])->withTrashed()->name('circuits.restore');
            Route::delete('/circuits/{circuit}/layouts/{circuitLayout}', [CircuitController::class, 'destroyLayout'])->name('circuits.layouts.destroy');
            Route::patch('/circuits/{circuit}/layouts/{circuitLayout}/restore', [CircuitController::class, 'restoreLayout'])->withTrashed()->name('circuits.layouts.restore');
            Route::patch('/events/{raceEvent}/restore', [RaceEventController::class, 'restore'])->withTrashed()->name('events.restore');
            Route::delete('/events/{raceEvent}', [RaceEventController::class, 'destroy'])->name('events.destroy');
            Route::put('/event-entries/{eventEntry}', [RaceEventOperationsController::class, 'updateEntry'])->name('events.entries.update');
            Route::delete('/event-entries/{eventEntry}', [RaceEventOperationsController::class, 'destroyEntry'])->name('events.entries.destroy');
            Route::put('/event-tasks/{eventTask}', [RaceEventOperationsController::class, 'updateTaskDetails'])->name('events.tasks.details');
            Route::delete('/event-tasks/{eventTask}', [RaceEventOperationsController::class, 'destroyTask'])->name('events.tasks.destroy');
            Route::put('/event-notes/{eventNote}', [RaceEventOperationsController::class, 'updateNote'])->name('events.notes.update');
            Route::delete('/event-notes/{eventNote}', [RaceEventOperationsController::class, 'destroyNote'])->name('events.notes.destroy');
            Route::put('/maintenance/{maintenanceSchedule}', [MaintenanceController::class, 'update'])->name('maintenance.update');
            Route::delete('/maintenance/{maintenanceSchedule}', [MaintenanceController::class, 'destroy'])->name('maintenance.destroy');
            Route::patch('/maintenance/{maintenanceSchedule}/restore', [MaintenanceController::class, 'restore'])->name('maintenance.restore');
            Route::delete('/maintenance/work-orders/{maintenanceWorkOrder}', [MaintenanceController::class, 'destroyWorkOrder'])->name('maintenance.work-orders.destroy');
            Route::put('/sessions/{session}', [SessionController::class, 'update'])->name('sessions.update');
            Route::post('/sessions/{session}/tyre-readings', [SessionController::class, 'storeTyreReading'])->name('sessions.tyre-readings.store');
            Route::post('/sessions/{session}/weather', [SessionController::class, 'storeWeather'])->middleware('throttle:6,1')->name('sessions.weather.store');
            Route::post('/sessions/{session}/weather-history', [SessionController::class, 'storeHistoricalWeather'])->middleware('throttle:6,1')->name('sessions.weather-history.store');
            Route::post('/sessions/{session}/weather-observations', [SessionController::class, 'storeWeatherObservation'])->middleware('throttle:30,1')->name('sessions.weather-observations.store');
            Route::delete('/telemetry/{telemetryImport}', [TelemetryController::class, 'destroy'])->name('telemetry.destroy');

            Route::post('/events', [RaceEventController::class, 'store'])->name('events.store');
            Route::patch('/events/{raceEvent}/status', [RaceEventController::class, 'updateStatus'])->name('events.status');
            Route::put('/drivers/{driver}', [RaceEventOperationsController::class, 'updateDriver'])->name('drivers.update');
            Route::delete('/drivers/{driver}', [RaceEventOperationsController::class, 'destroyDriver'])->name('drivers.destroy');
            Route::put('/events/{raceEvent}', [RaceEventController::class, 'update'])->name('events.update');
            Route::post('/drivers', [RaceEventOperationsController::class, 'storeDriver'])->name('drivers.store');
            Route::post('/events/{raceEvent}/entries', [RaceEventOperationsController::class, 'storeEntry'])->name('events.entries.store');
            Route::post('/events/{raceEvent}/schedule', [RaceEventOperationsController::class, 'storeScheduleItem'])->name('events.schedule.store');
            Route::patch('/event-schedule/{eventScheduleItem}', [RaceEventOperationsController::class, 'updateScheduleItem'])->name('events.schedule.update');
            Route::delete('/event-schedule/{eventScheduleItem}', [RaceEventOperationsController::class, 'destroyScheduleItem'])->name('events.schedule.destroy');
            Route::post('/events/{raceEvent}/tasks', [RaceEventOperationsController::class, 'storeTask'])->name('events.tasks.store');
            Route::post('/event-tasks/{eventTask}/duplicate', [RaceEventOperationsController::class, 'duplicateTask'])->name('events.tasks.duplicate');
            Route::patch('/event-tasks/{eventTask}', [RaceEventOperationsController::class, 'updateTask'])->name('events.tasks.update');
            Route::post('/events/{raceEvent}/notes', [RaceEventOperationsController::class, 'storeNote'])->name('events.notes.store');
            Route::post('/events/{raceEvent}/expenses', [RaceEventOperationsController::class, 'storeExpense'])->name('events.expenses.store');

            Route::post('/garage', [VehicleController::class, 'store'])->name('garage.store');
            Route::put('/garage/{vehicle}', [VehicleController::class, 'update'])->name('garage.update');
            Route::delete('/garage/{vehicle}', [VehicleController::class, 'destroy'])->name('garage.destroy');

            Route::put('/components/{component}', [ComponentController::class, 'update'])->name('components.update');
            Route::post('/components', [ComponentController::class, 'store'])->name('components.store');
            Route::delete('/components/{component}', [ComponentController::class, 'destroy'])->name('components.destroy');
            Route::post('/component-installations', [ComponentInstallationController::class, 'store'])
                ->name('component-installations.store');
            Route::patch('/component-installations/{componentInstallation}/remove', [ComponentInstallationController::class, 'remove'])
                ->name('component-installations.remove');

            Route::put('/configurations/{configuration}', [ConfigurationController::class, 'update'])->name('configurations.update');
            Route::post('/configurations', [ConfigurationController::class, 'store'])->name('configurations.store');
            Route::post('/configurations/{configuration}/versions', [ConfigurationController::class, 'storeVersion'])
                ->name('configurations.versions.store');
            Route::delete('/configurations/{configuration}', [ConfigurationController::class, 'destroy'])
                ->name('configurations.destroy');

            Route::post('/setups', [TechnicalSetupController::class, 'store'])->name('setups.store');
            Route::post('/setups/{technicalSetup}/duplicate', [TechnicalSetupController::class, 'duplicate'])->name('setups.duplicate');
            Route::put('/setups/{technicalSetup}', [TechnicalSetupController::class, 'update'])->name('setups.update');
            Route::delete('/setups/{technicalSetup}', [TechnicalSetupController::class, 'destroy'])->name('setups.destroy');

            Route::put('/circuits/{circuit}', [CircuitController::class, 'update'])->name('circuits.update');
            Route::post('/circuits/{circuit}/layouts', [CircuitController::class, 'storeLayout'])->name('circuits.layouts.store');
            Route::put('/circuits/{circuit}/layouts/{circuitLayout}', [CircuitController::class, 'updateLayout'])->name('circuits.layouts.update');
            Route::post('/circuits', [CircuitController::class, 'store'])->name('circuits.store');
            Route::post('/sessions', [SessionController::class, 'store'])->name('sessions.store');
            Route::post('/telemetry/import', [TelemetryController::class, 'store'])->name('telemetry.store');

            Route::patch('/maintenance/records/{maintenanceRecord}/event', [MaintenanceController::class, 'assignEvent'])->name('maintenance.records.event');
            Route::post('/maintenance', [MaintenanceController::class, 'store'])->name('maintenance.store');
            Route::post('/maintenance/work-orders', [MaintenanceController::class, 'storeWorkOrder'])
                ->name('maintenance.work-orders.store');
            Route::patch('/maintenance/work-orders/{maintenanceWorkOrder}', [MaintenanceController::class, 'updateWorkOrder'])->name('maintenance.work-orders.update');
            Route::post('/maintenance/work-orders/{maintenanceWorkOrder}/complete', [MaintenanceController::class, 'completeWorkOrder'])->name('maintenance.work-orders.complete');
            Route::post('/maintenance/{maintenanceSchedule}/complete', [MaintenanceController::class, 'complete'])
                ->name('maintenance.complete');

            Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
            Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        });
    });

    Route::get('/newsletter', [NewsletterPreferencesController::class, 'edit'])->name('newsletter.edit');
    Route::post('/newsletter', [NewsletterPreferencesController::class, 'update'])->name('newsletter.update');

    Route::middleware('can:manage-updates')
        ->prefix('studio')
        ->name('studio.')
        ->group(function () {
            Route::resource('updates', UpdateStudioController::class)->except('show');
            Route::get('updates/{update:slug}/media', [PublicUpdateController::class, 'preview'])->name('updates.media');
            Route::get('site', [StudioSiteManagementController::class, 'index'])->name('site.index');
            Route::view('design-system', 'studio.design-system')->name('design-system');
            Route::middleware(['can:manage-backups', 'password.confirm'])->prefix('backups')->name('backups.')->group(function (): void {
                Route::get('/', [StudioBackupController::class, 'index'])->name('index');
                Route::post('/', [StudioBackupController::class, 'store'])->middleware('throttle:3,1')->name('store');
                Route::post('export/{snapshot}', [StudioBackupController::class, 'export'])->where('snapshot', '[a-f0-9]{64}')->middleware('throttle:3,1')->name('export');
                Route::get('archives/{archive}', [StudioBackupController::class, 'download'])->where('archive', '[a-f0-9]{32}')->middleware('throttle:10,1')->name('download');
                Route::post('upload', [StudioBackupController::class, 'startUpload'])->middleware('throttle:3,1')->name('upload');
                Route::post('upload/{upload}', [StudioBackupController::class, 'chunk'])->where('upload', '[a-f0-9]{32}')->middleware('throttle:600,1')->name('chunk');
                Route::delete('upload', [StudioBackupController::class, 'cancelUpload'])->middleware('throttle:5,1')->name('cancel');
            });
            Route::post('privacy/{privacyRequest}/response', [PrivacyController::class, 'respond'])->middleware(['password.confirm', 'throttle:20,1'])->name('privacy.respond');
            Route::post('site/checks', [StudioSiteManagementController::class, 'run'])->middleware('throttle:3,1')->name('site.checks');
            Route::get('erp', [StudioErpController::class, 'index'])->name('erp.index');
            Route::post('erp/checks', [StudioErpController::class, 'run'])->middleware('throttle:3,1')->name('erp.checks');
            Route::get('f1-live', [F1LiveController::class, 'index'])->name('f1-live.index');
            Route::get('f1-live/feed', [F1LiveController::class, 'live'])->middleware('throttle:30,1,f1-feed')->name('f1-live.feed');
            Route::get('f1-live/events', [F1LiveController::class, 'events'])->middleware('throttle:12,1,f1-events')->name('f1-live.events');
            Route::get('f1-live/history', [F1LiveController::class, 'history'])->middleware('throttle:30,1,f1-history')->name('f1-live.history');
            Route::get('users', [UserStudioController::class, 'index'])->name('users.index');
            Route::patch('users/{user}/access', [UserStudioController::class, 'updateAccess'])->name('users.access');
        });
});

require __DIR__.'/settings.php';

require __DIR__.'/syspilot.php';

// Studio mailbox is independent from optional products.
Route::middleware(['auth', 'verified', 'can:manage-updates'])
    ->prefix('studio/mail')
    ->name('studio.mail.')
    ->group(function (): void {
        Route::get('/', [StudioMailboxController::class, 'index'])->name('index');
        Route::get('/compose', [StudioMailboxController::class, 'compose'])->name('compose');
        Route::post('/send', [StudioMailboxController::class, 'send'])->name('send');
        Route::post('/older', [StudioMailboxController::class, 'older'])->name('older');
        Route::patch('/{emailId}/read', [StudioMailboxController::class, 'read'])->where('emailId', '[A-Za-z0-9_-]+')->name('read');
        Route::get('/{emailId}', [StudioMailboxController::class, 'show'])->name('show');
        Route::post('/{emailId}/reply', [StudioMailboxController::class, 'reply'])->name('reply');
    });

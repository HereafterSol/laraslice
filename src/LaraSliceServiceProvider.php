<?php

namespace LaraSlice;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\ComponentAttributeBag;
use LaraSlice\Blueprint\BlueprintStudioController;
use LaraSlice\Commands\AuditPruneCommand;
use LaraSlice\Commands\BenchmarkGateCommand;
use LaraSlice\Commands\BlueprintApplyCommand;
use LaraSlice\Commands\BlueprintPlanCommand;
use LaraSlice\Commands\BlueprintValidateCommand;
use LaraSlice\Commands\CapabilityParityCommand;
use LaraSlice\Commands\LaraSliceMcpCommand;
use LaraSlice\Commands\MarketplaceGateCommand;
use LaraSlice\Commands\MediaPruneOrphansCommand;
use LaraSlice\Commands\NotificationsDigestFlushCommand;
use LaraSlice\Commands\PartyActivateCommand;
use LaraSlice\Commands\SkillPublishCommand;
use LaraSlice\Commands\SliceAbsorbCommand;
use LaraSlice\Commands\SliceAiCommand;
use LaraSlice\Commands\SliceAlterCommand;
use LaraSlice\Commands\SliceApprovalsCommand;
use LaraSlice\Commands\SliceApproveCommand;
use LaraSlice\Commands\SliceAuditExportCommand;
use LaraSlice\Commands\SliceAuditPruneCommand;
use LaraSlice\Commands\SliceCacheCommand;
use LaraSlice\Commands\SliceClearCommand;
use LaraSlice\Commands\SliceCodeMapCommand;
use LaraSlice\Commands\SliceConformanceCommand;
use LaraSlice\Commands\SliceCorpusCommand;
use LaraSlice\Commands\SliceDeployCommand;
use LaraSlice\Commands\SliceDeriveNavigationCommand;
use LaraSlice\Commands\SliceDeriveSchemaClosureCommand;
use LaraSlice\Commands\SliceDeriveSurfaceCommand;
use LaraSlice\Commands\SliceDestroyCommand;
use LaraSlice\Commands\SliceDiffCommand;
use LaraSlice\Commands\SliceDriftCommand;
use LaraSlice\Commands\SliceExportFlutterCommand;
use LaraSlice\Commands\SliceFieldCommand;
use LaraSlice\Commands\SliceFlowCommand;
use LaraSlice\Commands\SliceHistoryCommand;
use LaraSlice\Commands\SliceIndexCommand;
use LaraSlice\Commands\SliceInstallCommand;
use LaraSlice\Commands\SliceLifecycleCommand;
use LaraSlice\Commands\SliceLinksCommand;
use LaraSlice\Commands\SliceListCommand;
use LaraSlice\Commands\SliceMakeCommand;
use LaraSlice\Commands\SliceMigrateJsonToYamlCommand;
use LaraSlice\Commands\SliceOperateCommand;
use LaraSlice\Commands\SlicePlanDraftCommand;
use LaraSlice\Commands\SlicePortabilityCommand;
use LaraSlice\Commands\SlicePortCommand;
use LaraSlice\Commands\SliceProvenanceCommand;
use LaraSlice\Commands\SlicePublishCommand;
use LaraSlice\Commands\SliceQualifyRoutesCommand;
use LaraSlice\Commands\SliceRegenArtefactsCommand;
use LaraSlice\Commands\SliceRegenFormCommand;
use LaraSlice\Commands\SliceRepairCommand;
use LaraSlice\Commands\SliceRollbackCommand;
use LaraSlice\Commands\SliceSbomCommand;
use LaraSlice\Commands\SliceScheduledEffectsCommand;
use LaraSlice\Commands\SliceSeedCommand;
use LaraSlice\Commands\SliceSyncCommand;
use LaraSlice\Commands\SliceToggleCommand;
use LaraSlice\Commands\SliceUiPruneCommand;
use LaraSlice\Commands\SliceValidateCommand;
use LaraSlice\Commands\SliceVerifyCommand;
use LaraSlice\Commands\SliceWipeCommand;
use LaraSlice\Commands\SliceWizardCommand;
use LaraSlice\Commands\StudioRestoreDrillCommand;
use LaraSlice\Commands\TelemetryProbeCommand;
use LaraSlice\Commands\WorkflowExportCommand;
use LaraSlice\Commands\WorkflowSlaCheckCommand;
use LaraSlice\Commands\WorkflowTransitionCommand;
use LaraSlice\Core\Ai\AiChatController;
use LaraSlice\Core\Ai\AiEngine;
use LaraSlice\Core\Ai\McpServer;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Lifecycle\SliceLifecycleRegistry;
use LaraSlice\Core\Metadata\ConfirmationController;
use LaraSlice\Core\Metadata\ExplorerController;
use LaraSlice\Core\Metadata\MetadataController;
use LaraSlice\Core\Metadata\MetadataProjector;
use LaraSlice\Core\Metadata\WriteApprovalController;
use LaraSlice\Core\Observability\Telemetry;
use LaraSlice\Core\Observability\TelemetryExporter;
use LaraSlice\Core\Security\Access;
use LaraSlice\Core\Security\PermissionOverrides;
use LaraSlice\Core\Security\UserPermissionTypeController;
use LaraSlice\Core\Workflow\Events\WorkflowTransitioned;
use LaraSlice\Core\Workflow\Listeners\NotifyWorkflowTransition;
use LaraSlice\Http\Controllers\AdminModeController;
use LaraSlice\Http\Controllers\BulkActionController;
use LaraSlice\Http\Controllers\InstalledSliceController;
use LaraSlice\Http\Controllers\ListViewController;
use LaraSlice\Http\Controllers\NavController;
use LaraSlice\Http\Controllers\OptionsController;
use LaraSlice\Http\Controllers\PublicRecordController;
use LaraSlice\Http\Controllers\RecordActionController;
use LaraSlice\Http\Controllers\RecordExtrasController;
use LaraSlice\Http\Controllers\RecordPrintController;
use LaraSlice\Http\Middleware\AuthorizeInstalledSlice;
use LaraSlice\Http\Middleware\SecurityHeaders;
use LaraSlice\Http\Middleware\SetLocale;
use LaraSlice\Http\Middleware\TelemetryMiddleware;
use LaraSlice\Slices\ApiTokens\Models\ApiPersonalAccessToken;
use LaraSlice\Slices\Auth\Middleware\EnsurePrivilegedMfaVerified;
use LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Contracts\VirusScanner;
use LaraSlice\Slices\FileMedia\Services\GdImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Services\NoOpVirusScanner;
use LaraSlice\Slices\FileMedia\Services\NullImageVariantGenerator;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;
use LaraSlice\Slices\Notifications\Services\SyncJobDispatcher;
use LaraSlice\Slices\Party\Services\PartyGate;
use LaraSlice\Slices\Party\Services\PartyService;
use LaraSlice\Slices\QueuesJobs\Services\QueueJobDispatcher;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Support\DashboardUi;
use LaraSlice\Support\SchemaCache;
use LaraSlice\Support\SettingsUi;
use LaraSlice\Wizard\Middleware\AuthorizeStudio;
use LaraSlice\Wizard\Middleware\GuardStudioWrites;
use LaraSlice\Wizard\Middleware\ServerTiming;
use LaraSlice\Wizard\StudioPermissions;
use LaraSlice\Wizard\WizardController;
use Laravel\Sanctum\Sanctum;
use Livewire\Blaze\Blaze;
use TailwindMerge\TailwindMerge;

class LaraSliceServiceProvider extends ServiceProvider
{
    /** Package version reported to MCP clients and the AI copilot. Bump with each release. */
    public const VERSION = '2.3.0';

    public function register(): void
    {
        // API Tokens slice (declaration 0.1.0): swap Sanctum's
        // personal access token model for the package model whose
        // findToken() excludes revoked tokens — a revoked token
        // must not authenticate, for any issuer. Always on (not
        // gated): revocation is a state on the shared store.
        if (class_exists(Sanctum::class)) {
            Sanctum::usePersonalAccessTokenModel(
                ApiPersonalAccessToken::class
            );
        }

        // Notifications slice (declaration 0.1.0, NT-R7): bind the
        // job-dispatcher port to the shipped synchronous default.
        // A Queues/Jobs slice later rebinds this interface — no
        // Notifications call site changes. bindIf: a host/QJ
        // binding registered earlier wins.
        $this->app->bindIf(
            JobDispatcherInterface::class,
            SyncJobDispatcher::class
        );

        // File/Media slice (declaration 0.2.0, FM-R6/R7): bind the
        // scan + variant ports to the shipped defaults — the
        // NO-OP scanner (clearly marked; require_scan fails
        // closed against it) and the REAL GD variant generator
        // (decode-bomb-guarded, re-encoding). When GD is absent
        // the null generator is bound instead and uploads simply
        // get no auto-variants. bindIf: a host binding wins.
        $this->app->bindIf(
            VirusScanner::class,
            NoOpVirusScanner::class
        );
        $this->app->bindIf(
            ImageVariantGenerator::class,
            extension_loaded('gd')
                ? GdImageVariantGenerator::class
                : NullImageVariantGenerator::class
        );

        // 1. Merge configuration
        $this->mergeConfigFrom(__DIR__.'/../config/laraslice.php', 'laraslice');

        // 2. Register SliceManager & Phase A Lifecycle Registry Singletons
        $this->app->singleton(SliceManager::class, function ($app) {
            return new SliceManager($app);
        });
        $this->app->singleton(SliceLifecycleRegistry::class, function () {
            return new SliceLifecycleRegistry;
        });

        // 3. Register AiEngine Singleton
        $this->app->singleton(AiEngine::class, function ($app) {
            return new AiEngine($app->make(SliceManager::class));
        });

        // Observability (P1 OTel contract): one Telemetry spine for
        // traces/metrics/logs. Exporter defaults to null (off) —
        // fromConfig only builds a real exporter on explicit opt-in.
        $this->app->singleton(
            Telemetry::class,
            fn () => Telemetry::fromConfig()
        );
        $this->app->bindIf(
            TelemetryExporter::class,
            fn ($app) => $app->make(Telemetry::class)->exporter()
        );

        // 4. Register McpServer Singleton
        $this->app->singleton(McpServer::class, function ($app) {
            return new McpServer(
                $app->make(AiEngine::class),
                $app->make(SliceManager::class),
                $app->make(MetadataProjector::class)
            );
        });
    }

    public function boot(): void
    {
        // Queues/Jobs slice (declaration 0.1.0, QJ-R3): while the
        // Queues gate is on, rebind the NT-R7 dispatch port to the
        // real queue-backed dispatcher. Gate off → NT keeps its
        // shipped SyncJobDispatcher default. No NT/WH call site
        // changes either way.
        if (QueuesGate::enabled()) {
            $this->app->bind(
                JobDispatcherInterface::class,
                QueueJobDispatcher::class
            );
        }

        // Blaze safety net (performance programme, 9 Nov 2026):
        // the starter stubs annotate slot-free leaf components
        // (icon, spinner, separator) with @blaze(memo: true).
        // When livewire/blaze is installed it registers the
        // directive itself; when it is not, an unknown directive
        // would leak into the rendered HTML as literal text —
        // so register a no-op that simply drops the annotation.
        // Directory-scope Blaze::optimize() is deliberately NOT
        // enabled by the framework: in this stack it silently
        // drops slotted/pushed content (measured spike, the
        // directory filter strip vanished from the HTML).
        if (! class_exists(Blaze::class)) {
            Blade::directive('blaze', static fn () => '');
        }

        // Register the twMerge attribute macro used by the published BlatUI components,
        // unless the host app already provides one (e.g. via gehrisandro/tailwind-merge-laravel)
        // The binding is per application; macros are static and outlive it (tests, Octane), so bind every boot.
        $this->app->singletonIf(TailwindMerge::class, fn () => TailwindMerge::instance());

        if (! ComponentAttributeBag::hasMacro('twMerge')) {
            ComponentAttributeBag::macro('twMerge', function (...$args) {
                $this->attributes['class'] = app(TailwindMerge::class)->merge($args, $this->attributes['class'] ?? '');

                return $this;
            });
        }

        // 0. Register Blueprint userstamps & auditStamps macros for enterprise auditability
        Blueprint::macro('userstamps', function () {
            $this->unsignedBigInteger('created_by')->nullable()->index();
            $this->unsignedBigInteger('updated_by')->nullable()->index();
        });

        Blueprint::macro('dropUserstamps', function () {
            $this->dropColumn(['created_by', 'updated_by']);
        });

        Blueprint::macro('softUserstamps', function () {
            $this->unsignedBigInteger('deleted_by')->nullable()->index();
        });

        Blueprint::macro('dropSoftUserstamps', function () {
            $this->dropColumn(['deleted_by']);
        });

        Blueprint::macro('auditStamps', function () {
            $this->timestamps();
            $this->unsignedBigInteger('created_by')->nullable()->index();
            $this->unsignedBigInteger('updated_by')->nullable()->index();
            $this->softDeletes();
            $this->unsignedBigInteger('deleted_by')->nullable()->index();
        });

        // 1. Register Artisan CLI Commands
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/laraslice.php' => config_path('laraslice.php'),
            ], 'laraslice-config');

            $this->publishes([
                __DIR__.'/../resources/stubs/starter/views/welcome.blade.php' => resource_path('views/welcome.blade.php'),
            ], 'laraslice-starter');

            $this->publishes([
                __DIR__.'/../resources/kits/replica.css' => public_path('css/replica-kit.css'),
            ], 'laraslice-kits');

            // sc-* core design system (Step 4): semantic layer over
            // the canonical tokens; import after blatui.css or use
            // standalone (house fallbacks are baked in).
            $this->publishes([
                __DIR__.'/../resources/assets/sc-design-system.css' => resource_path('css/sc.css'),
            ], 'laraslice-design');

            // i18n (P1): core UI translations en/ar/ur + RTL layer.
            // Host overrides land in lang/vendor/laraslice/{locale}.
            $this->publishes([
                __DIR__.'/../lang' => lang_path('vendor/laraslice'),
                __DIR__.'/../resources/assets/rtl.css' => resource_path('css/rtl.css'),
            ], 'laraslice-i18n');

            $this->commands([
                SliceInstallCommand::class,
                SliceMakeCommand::class,
                SliceWizardCommand::class,
                SliceFieldCommand::class,
                SliceUiPruneCommand::class,
                SliceListCommand::class,
                SliceSeedCommand::class,
                SliceToggleCommand::class,
                SliceWipeCommand::class,
                SliceDestroyCommand::class,
                SliceExportFlutterCommand::class,
                SliceAiCommand::class,
                BlueprintValidateCommand::class,
                BlueprintPlanCommand::class,
                BlueprintApplyCommand::class,
                SliceSyncCommand::class,
                SliceHistoryCommand::class,
                SliceProvenanceCommand::class,
                SliceSbomCommand::class,
                SliceAuditExportCommand::class,
                SliceApprovalsCommand::class,
                SliceApproveCommand::class,
                SliceDiffCommand::class,
                SliceLinksCommand::class,
                SliceQualifyRoutesCommand::class,
                SliceMigrateJsonToYamlCommand::class,
                SlicePortCommand::class,
                SliceDeriveSurfaceCommand::class,
                SliceDeriveNavigationCommand::class,
                SliceDeriveSchemaClosureCommand::class,
                SliceCacheCommand::class,
                SliceRepairCommand::class,
                SliceRegenFormCommand::class,
                SliceRegenArtefactsCommand::class,
                SliceAlterCommand::class,
                SliceAbsorbCommand::class,
                SlicePlanDraftCommand::class,
                SliceFlowCommand::class,
                SliceOperateCommand::class,
                SlicePortabilityCommand::class,
                SliceIndexCommand::class,
                SliceDriftCommand::class,
                BenchmarkGateCommand::class,
                CapabilityParityCommand::class,
                MarketplaceGateCommand::class,
                SliceCodeMapCommand::class,
                SliceConformanceCommand::class,
                SliceCorpusCommand::class,
                SliceValidateCommand::class,
                SliceVerifyCommand::class,
                SliceRollbackCommand::class,
                SliceDeployCommand::class,
                StudioRestoreDrillCommand::class,
                SliceClearCommand::class,
                SlicePublishCommand::class,
                AuditPruneCommand::class,
                SliceAuditPruneCommand::class,
                SliceScheduledEffectsCommand::class,
                LaraSliceMcpCommand::class,
                SkillPublishCommand::class,
                WorkflowTransitionCommand::class,
                WorkflowSlaCheckCommand::class,
                WorkflowExportCommand::class,
                PartyActivateCommand::class,
                NotificationsDigestFlushCommand::class,
                MediaPruneOrphansCommand::class,
                SliceLifecycleCommand::class,
                TelemetryProbeCommand::class,
            ]);

            if (config('laraslice.audit.auto_prune')) {
                $this->callAfterResolving(Schedule::class, function ($schedule) {
                    $schedule->command('laraslice:audit:prune', ['--force' => true])->daily()->withoutOverlapping();
                });
            }

            // Declared scheduled effects (D-079): slice Hearts declare
            // settings sweeps + derivation recomputes under `effects`;
            // one daily tick runs them all.
            if (config('laraslice.effects.schedule', true)) {
                $this->callAfterResolving(Schedule::class, function ($schedule) {
                    $schedule->command('slice:run-effects')->daily()->withoutOverlapping();
                });
            }
        }

        // 2. Load Core Migrations & Views
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/Wizard/views', 'laraslice');
        // The starter UI components, so package pages share the copies published to host apps
        $this->loadViewsFrom(dirname(__DIR__).'/resources/stubs/starter/views/components/ui', 'laraslice-ui');
        // Fallback resolution for x-ui.* (UI rebuild S2): package
        // views may use blessed primitives an older install has
        // not published yet. The host app's own published copies
        // resolve first (standard view lookup); this path only
        // fills the gaps, so a framework update can never 500 an
        // existing install over a missing component file.
        Blade::anonymousComponentPath(
            dirname(__DIR__).'/resources/stubs/starter/views/components', 'ui'
        );
        // Same fallback for plain @include('components.ui.*')
        // inside those components (data-table includes its
        // controls/filterbar partials): without it a host that
        // never published the starter components 500s on core
        // pages (Users directory, MFA console). App view paths
        // resolve first; this only fills gaps.
        View::addLocation(
            dirname(__DIR__).'/resources/stubs/starter/views'
        );

        $this->registerRateLimiters();

        // i18n (P1): core translations (en/ar/ur core UI strings).
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'laraslice');

        // Core middleware pushes are DEFERRED to booted(): a Laravel
        // 11+ host's bootstrap/app.php withMiddleware() callback runs
        // after provider boot and rebuilds the web/api groups from
        // defaults, silently wiping anything pushed during boot
        // (measured on Certifusion, 12 Dec 2026 — SecurityHeaders,
        // SetLocale and TelemetryMiddleware were all absent).
        // Each middleware also re-checks its config flag per request,
        // so disabling in config always takes effect.
        $this->app->booted(function () {
            $router = $this->app->make(Router::class);
            // Security response headers (audit B14), web by default.
            if (config('laraslice.security.enabled', true)) {
                $router->pushMiddlewareToGroup('web', SecurityHeaders::class);
            }
            // Locale resolution on web (stale published config without
            // an i18n section still gets en/ar/ur defaults).
            if (config('laraslice.i18n.enabled', true)) {
                $router->pushMiddlewareToGroup('web', SetLocale::class);
            }
            // Observability correlation spine on web + api; export
            // remains off unless config opts in.
            if (config('laraslice.observability.enabled', true)) {
                $router->pushMiddlewareToGroup('web', TelemetryMiddleware::class);
                $router->pushMiddlewareToGroup('api', TelemetryMiddleware::class);
            }
        });

        // Workflow approval notifications (database channel, inert
        // until the host app migrates the notifications table).
        Event::listen(
            WorkflowTransitioned::class,
            NotifyWorkflowTransition::class
        );

        // Schema checks are cached per process; forget them whenever the schema changes
        Event::listen(MigrationsEnded::class, fn () => SchemaCache::flush());

        // Party slice (SliceContract declaration 0.1.0), Mode B: when
        // the Party domain is enabled, a newly created principal gets
        // its Person party + 1:1 link in the same flow. Inert in
        // Mode A — no listener is registered at all.
        if (PartyGate::enabled()) {
            User::created(function ($user) {
                PartyService::createPersonPartyForPrincipal($user, 'system:registration');
            });
        }

        // Declared record actions (L3): one endpoint for every
        // slice's Heart-declared ui.actions — adoption is by
        // declaration alone, independent of the wizard/studio.
        Route::prefix('laraslice')->middleware(['web', 'auth'])->group(function () {
            // Admin Mode / Business Mode switch (owner directive
            // 10 Dec 2026): session mode, audit-logged entry.
            Route::post('/admin-mode', AdminModeController::class)
                ->name('laraslice.admin_mode');
            Route::post('/record-actions/{prefix}/{id}/{action}', RecordActionController::class)
                ->name('laraslice.record_action');
            // Built-in Print record action (D-083): one printable
            // record view for every slice.
            Route::get('/record-print/{prefix}/{id}', RecordPrintController::class)
                ->name('laraslice.record_print');
            Route::post('/bulk-actions/{prefix}/{action}', BulkActionController::class)
                ->name('laraslice.bulk_action');
            // Per-user permission types: the employee hub
            // Permissions tab's write endpoints (the controller
            // gates on the employee edit ability / super personas).
            Route::post('/user-permissions/{userId}', [UserPermissionTypeController::class, 'update'])
                ->whereNumber('userId')
                ->name('laraslice.user_permissions.update');
            Route::post('/user-permissions/{userId}/reset', [UserPermissionTypeController::class, 'reset'])
                ->whereNumber('userId')
                ->name('laraslice.user_permissions.reset');
            // Lazy navigation (Stage C-1): the palette index
            // and per-group sidebar items the shell no longer
            // renders into every page.
            Route::get('/nav-index', [NavController::class, 'index'])
                ->name('laraslice.nav_index');
            Route::get('/nav-group', [NavController::class, 'group'])
                ->name('laraslice.nav_group');
            // Dynamic field options (Stage C-5): records of
            // the slice a dynamic-link field currently targets.
            Route::get('/options/slice-records', [OptionsController::class, 'sliceRecords'])
                ->name('laraslice.options.slice_records');
            // fetch_from reads (Seat 1): declared fetches only.
            Route::get('/options/fetch', [OptionsController::class, 'fetch'])
                ->name('laraslice.options.fetch');
            // Record workplace (Seat 2): notes, attachments,
            // tags, shares and assignment for any slice's
            // records — the rail + Notes tab write endpoints.
            Route::post('/records/{slice}/{id}/notes', [RecordExtrasController::class, 'noteStore'])
                ->name('laraslice.records.notes.store');
            Route::delete('/records/{slice}/{id}/notes/{note}', [RecordExtrasController::class, 'noteDestroy'])
                ->name('laraslice.records.notes.destroy');
            Route::post('/records/{slice}/{id}/attachments', [RecordExtrasController::class, 'attachmentStore'])
                ->name('laraslice.records.attachments.store');
            Route::get('/records/{slice}/{id}/attachments/{attachment}/download', [RecordExtrasController::class, 'attachmentDownload'])
                ->name('laraslice.records.attachments.download');
            Route::delete('/records/{slice}/{id}/attachments/{attachment}', [RecordExtrasController::class, 'attachmentDestroy'])
                ->name('laraslice.records.attachments.destroy');
            Route::post('/records/{slice}/{id}/tags', [RecordExtrasController::class, 'tagStore'])
                ->name('laraslice.records.tags.store');
            Route::delete('/records/{slice}/{id}/tags/{tag}', [RecordExtrasController::class, 'tagDestroy'])
                ->name('laraslice.records.tags.destroy');
            Route::post('/records/{slice}/{id}/shares', [RecordExtrasController::class, 'shareStore'])
                ->name('laraslice.records.shares.store');
            Route::delete('/records/{slice}/{id}/shares/{share}', [RecordExtrasController::class, 'shareDestroy'])
                ->name('laraslice.records.shares.destroy');
            Route::post('/records/{slice}/{id}/assign', [RecordExtrasController::class, 'assign'])
                ->name('laraslice.records.assign');
            // Saved list views (Seat 3): the List View
            // switcher's store / apply / remove endpoints.
            Route::post('/list-views', [ListViewController::class, 'store'])
                ->name('laraslice.list_views.store');
            Route::get('/list-views/{view}/apply', [ListViewController::class, 'apply'])
                ->name('laraslice.list_views.apply');
            Route::delete('/list-views/{view}', [ListViewController::class, 'destroy'])
                ->name('laraslice.list_views.destroy');
        });

        // Public record links (ui.public_link): unauthenticated,
        // token-gated by the record's own hash column.
        Route::prefix('laraslice')->middleware(['web'])->group(function () {
            Route::get('/public/{prefix}/{token}', PublicRecordController::class)
                ->name('laraslice.public_record');
        });

        // Phase A Installed Slices lifecycle surface (view + uninstall),
        // gated behind config('laraslice.lifecycle.enabled') and server-side RBAC.
        if (config('laraslice.lifecycle.enabled', true) && config('laraslice.lifecycle.routes_enabled', true)) {
            $lifecyclePrefix = trim((string) config('laraslice.lifecycle.route_prefix', 'installed-slices'), '/');
            Route::prefix($lifecyclePrefix)
                ->middleware(['web', 'auth'])
                ->group(function () {
                    Route::get('/{slice}', [InstalledSliceController::class, 'show'])
                        ->middleware(AuthorizeInstalledSlice::class.':view')
                        ->name('laraslice.installed_slices.show');
                    Route::post('/{slice}/uninstall', [InstalledSliceController::class, 'uninstall'])
                        ->middleware(AuthorizeInstalledSlice::class.':uninstall')
                        ->name('laraslice.installed_slices.uninstall');
                });
        }

        // 3. Register Wizard Routes. Every route needs studio.access; writes need the
        // matching studio.* permission so read access never unlocks code generation.
        // Phase 0 (Decision 14): routes register ONLY when the wizard
        // is enabled AND the environment is allowlisted AND the
        // configured database is not a declared production host —
        // absence over flags.
        if (config('laraslice.wizard.enabled', false)
            && StudioPermissions::environmentAllowed()
            && ! StudioPermissions::productionDsnMatches()) {
            $wizardMiddleware = config('laraslice.wizard.middleware', ['web', 'auth']);
            // Phase 0 (R3 gap): the privileged-MFA guard rides on
            // every Studio route — a privileged principal whose
            // session never verified its second factor is parked
            // back into the MFA flow instead of reaching Studio.
            $wizardMiddleware[] = EnsurePrivilegedMfaVerified::class;
            $wizardMiddleware[] = ServerTiming::class;
            $studio = AuthorizeStudio::class;
            $guard = GuardStudioWrites::class;

            Route::prefix('laraslice')->middleware($wizardMiddleware)->group(function () use ($studio, $guard) {
                Route::middleware("{$studio}:studio.access")->group(function () use ($guard) {
                    Route::get('/studio', [BlueprintStudioController::class, 'shell'])->name('laraslice.studio');
                    Route::get('/studio/panel/{mode}', [BlueprintStudioController::class, 'panel'])->name('laraslice.studio.panel');
                    Route::get('/studio/blueprint/draft', [BlueprintStudioController::class, 'blueprintDraft'])->name('laraslice.studio.blueprint_draft');
                    Route::get('/studio/blueprint/presets', [BlueprintStudioController::class, 'blueprintPresets'])->name('laraslice.studio.blueprint_presets');
                    Route::get('/studio/blueprint/js-yaml', [BlueprintStudioController::class, 'blueprintJsYaml'])->name('laraslice.studio.blueprint_js_yaml');
                    Route::get('/studio/blueprint/design-factory', [BlueprintStudioController::class, 'blueprintDesignFactory'])->name('laraslice.studio.blueprint_design_factory');
                    Route::get('/studio/wizard-factory', [WizardController::class, 'wizardFactory'])->name('laraslice.studio.wizard_factory');
                    Route::get('/studio/blueprint/porting-modal', [BlueprintStudioController::class, 'blueprintPortingModal'])->name('laraslice.studio.blueprint_porting_modal');
                    Route::get('/studio/blueprint/library', [BlueprintStudioController::class, 'blueprintLibraryIndex'])->name('laraslice.studio.blueprint_library');
                    Route::get('/studio/blueprint/library/{slug}', [BlueprintStudioController::class, 'blueprintLibraryShow'])->name('laraslice.studio.blueprint_library_show');
                    // Proposal #1: the runtime metadata projection —
                    // the discovery ladder's first two rungs (compact
                    // fleet index, per-slice describe). Read-only and
                    // behind the same studio.access gate as the shell.
                    Route::get('/studio/metadata', [MetadataController::class, 'index'])->name('laraslice.studio.metadata');
                    Route::get('/studio/metadata/{slice}', [MetadataController::class, 'describe'])->name('laraslice.studio.metadata_slice');
                    // Proposal #2: the per-slice schema contract +
                    // the executable form (Explorer) over it.
                    Route::get('/studio/metadata/{slice}/schema', [MetadataController::class, 'schema'])->name('laraslice.studio.metadata_schema');
                    Route::get('/studio/explorer/{slice}', [ExplorerController::class, 'show'])->name('laraslice.studio.explorer');
                    Route::get('/studio/operate/release-status', [BlueprintStudioController::class, 'operateReleaseStatus'])->name('laraslice.studio.operate_release_status');
                    Route::get('/studio/operate/drift', [BlueprintStudioController::class, 'operateDriftCompare'])->name('laraslice.studio.operate_drift');
                    Route::middleware($guard)->group(function () {
                        // Proposal #4: the Explorer's write
                        // confirmation seat — propose (issue a
                        // signed token + approval spec) and
                        // execute (verify, then dispatch).
                        Route::post('/studio/confirm/propose', [ConfirmationController::class, 'propose'])->name('laraslice.studio.confirm_propose');
                        Route::post('/studio/confirm/execute', [ConfirmationController::class, 'execute'])->name('laraslice.studio.confirm_execute');
                        // Decision 13: out-of-band approval of agent
                        // write proposals — human-only ability.
                        Route::post('/studio/approvals/{id}/decide', [WriteApprovalController::class, 'decide'])->middleware(AuthorizeStudio::class.':studio.approve')->name('laraslice.studio.approval_decide');
                        Route::post('/studio/blueprint/draft', [BlueprintStudioController::class, 'blueprintDraftSave'])->name('laraslice.studio.blueprint_draft_save');
                        Route::post('/studio/blueprint/library', [BlueprintStudioController::class, 'blueprintLibraryStore'])->name('laraslice.studio.blueprint_library_store');
                        Route::delete('/studio/blueprint/library/{slug}', [BlueprintStudioController::class, 'blueprintLibraryDestroy'])->name('laraslice.studio.blueprint_library_destroy');
                        Route::post('/studio/blueprint/draft-from-brief', [BlueprintStudioController::class, 'draftFromBrief'])->name('laraslice.studio.blueprint_draft_from_brief');
                        Route::post('/studio/blueprint/validate', [BlueprintStudioController::class, 'blueprintValidate'])->name('laraslice.studio.blueprint_validate');
                        Route::post('/studio/mind-seed/apply', [BlueprintStudioController::class, 'applyMindSeed'])->name('laraslice.studio.mind_seed_apply');
                        Route::post('/studio/plan/propose-journeys', [BlueprintStudioController::class, 'proposeMindJourneys'])->name('laraslice.studio.plan_propose_journeys');
                        Route::post('/studio/plan/preview', [BlueprintStudioController::class, 'planPreview'])->name('laraslice.studio.plan_preview');
                        Route::post('/studio/plan/impact', [BlueprintStudioController::class, 'planImpact'])->name('laraslice.studio.plan_impact');
                        Route::post('/studio/plan/save', [BlueprintStudioController::class, 'planSave'])->name('laraslice.studio.plan_save');
                        Route::post('/studio/plan/migrate', [BlueprintStudioController::class, 'planMigrate'])->name('laraslice.studio.plan_migrate');
                        Route::post('/studio/operate/backup', [BlueprintStudioController::class, 'operateBackup'])->middleware(AuthorizeStudio::class.':studio.migrate')->name('laraslice.studio.operate_backup');
                        Route::post('/studio/operate/manual', [BlueprintStudioController::class, 'operateManual'])->middleware(AuthorizeStudio::class.':studio.migrate')->name('laraslice.studio.operate_manual');
                        Route::post('/studio/operate/backup-drill', [BlueprintStudioController::class, 'operateBackupDrill'])->middleware(AuthorizeStudio::class.':studio.migrate')->name('laraslice.studio.operate_backup_drill');
                        Route::post('/studio/operate/backup-stream', [BlueprintStudioController::class, 'operateBackupStream'])->middleware(AuthorizeStudio::class.':studio.migrate')->name('laraslice.studio.operate_backup_stream');
                        Route::post('/studio/plan/save-stream', [BlueprintStudioController::class, 'planSaveStream'])->middleware(AuthorizeStudio::class.':studio.create')->name('laraslice.studio.plan_save_stream');
                    });
                });
            });

            Route::prefix('laraslice/wizard')->middleware($wizardMiddleware)->group(function () use ($studio, $guard) {
                Route::middleware("{$studio}:studio.access")->group(function () use ($studio, $guard) {
                    Route::get('/', [WizardController::class, 'show'])->name('laraslice.wizard');
                    Route::get('/studio', [WizardController::class, 'studio'])->name('laraslice.wizard.studio');
                    Route::get('/blueprint', [BlueprintStudioController::class, 'show'])->name('laraslice.wizard.blueprint');
                    Route::get('/schema-studio', [WizardController::class, 'schemaStudio'])->name('laraslice.wizard.schema_studio');
                    Route::get('/slices', [WizardController::class, 'listSlices'])->name('laraslice.wizard.slices');
                    Route::get('/slices/{slice}', [WizardController::class, 'showSlice'])->name('laraslice.wizard.slices.show');
                    Route::get('/slice-impact', [WizardController::class, 'sliceImpact'])->name('laraslice.wizard.slice_impact');
                    Route::get('/declaration-history', [WizardController::class, 'declarationHistory'])->name('laraslice.wizard.declaration_history');
                    Route::get('/declaration-history/diff', [WizardController::class, 'declarationHistoryDiff'])->name('laraslice.wizard.declaration_history_diff');
                    Route::get('/declaration-history/revert-plan', [WizardController::class, 'declarationHistoryRevertPlan'])->name('laraslice.wizard.declaration_history_revert_plan');
                    Route::post('/declaration-history/revert', [WizardController::class, 'declarationHistoryRevert'])->middleware(["{$studio}:studio.create", $guard])->name('laraslice.wizard.declaration_history_revert');
                    Route::get('/audit-logs', [WizardController::class, 'getAuditLogs'])->name('laraslice.wizard.audit_logs');
                    Route::post('/copilot/chat', [WizardController::class, 'copilotChat'])->name('laraslice.wizard.copilot_chat');
                });

                // Toggle / seed / wipe / destroy check their own fine-grained permissions in the controller
                Route::middleware(["{$studio}:studio.access", $guard])->group(function () {
                    Route::post('/toggle-slice', [WizardController::class, 'toggleSlice'])->name('laraslice.wizard.toggle_slice');
                    Route::post('/toggle-domain', [WizardController::class, 'toggleDomain'])->name('laraslice.wizard.toggle_domain');
                    Route::post('/seed-slice', [WizardController::class, 'seedSlice'])->name('laraslice.wizard.seed_slice');
                    Route::post('/seed-domain', [WizardController::class, 'seedDomain'])->name('laraslice.wizard.seed_domain');
                    Route::post('/wipe-slice', [WizardController::class, 'wipeSlice'])->name('laraslice.wizard.wipe_slice');
                    Route::post('/wipe-domain', [WizardController::class, 'wipeDomain'])->name('laraslice.wizard.wipe_domain');
                    Route::post('/destroy-slice', [WizardController::class, 'destroySlice'])->name('laraslice.wizard.destroy_slice');
                    Route::post('/destroy-domain', [WizardController::class, 'destroyDomain'])->name('laraslice.wizard.destroy_domain');
                });

                Route::middleware(["{$studio}:studio.access", "{$studio}:studio.create", $guard])->group(function () {
                    Route::post('/generate', [WizardController::class, 'generate'])->name('laraslice.wizard.generate');
                    Route::get('/generate-progress', [WizardController::class, 'generateProgress'])->name('laraslice.wizard.generate_progress');
                    Route::post('/add-field', [WizardController::class, 'addField'])->name('laraslice.wizard.add_field');
                    Route::post('/add-fields-batch', [WizardController::class, 'addFieldsBatch'])->name('laraslice.wizard.add_fields_batch');
                    Route::post('/add-child-table', [WizardController::class, 'addChildTable'])->name('laraslice.wizard.add_child_table');
                    Route::post('/update-navigation', [WizardController::class, 'updateNavigation'])->name('laraslice.wizard.update_nav');
                    Route::post('/rollback-version', [WizardController::class, 'rollbackVersion'])->name('laraslice.wizard.rollback_version');
                    Route::post('/sync-fields', [WizardController::class, 'syncFields'])->name('laraslice.wizard.sync_fields');
                    Route::post('/save-studio-config', [WizardController::class, 'saveStudioConfig'])->name('laraslice.wizard.save_studio_config');
                    Route::post('/preview-studio-config', [WizardController::class, 'previewStudioConfig'])->name('laraslice.wizard.preview_studio_config');
                    Route::post('/sync-manifest', [WizardController::class, 'syncManifest'])->name('laraslice.wizard.sync_manifest');
                    Route::post('/save-relationships', [WizardController::class, 'saveRelationships'])->name('laraslice.wizard.save_relationships');
                    Route::post('/batch-generate', [WizardController::class, 'batchGenerate'])->name('laraslice.wizard.batch_generate');
                    Route::post('/domain-suite', [WizardController::class, 'generateDomainSuite'])->name('laraslice.wizard.domain_suite');
                });

                Route::middleware(["{$studio}:studio.access", "{$studio}:studio.blueprint", $guard])->group(function () {
                    Route::post('/blueprint/plan', [BlueprintStudioController::class, 'plan'])->name('laraslice.wizard.blueprint.plan');
                    Route::post('/blueprint/apply', [BlueprintStudioController::class, 'apply'])->name('laraslice.wizard.blueprint.apply');
                    Route::post('/blueprint/introspect', [BlueprintStudioController::class, 'introspect'])->name('laraslice.wizard.blueprint.introspect');
                });

                Route::middleware(["{$studio}:studio.access", "{$studio}:studio.migrate", $guard])->group(function () {
                    Route::post('/migrate', [WizardController::class, 'runMigration'])->name('laraslice.wizard.migrate');
                    Route::post('/blueprint/migrate', [BlueprintStudioController::class, 'runMigrations'])->name('laraslice.wizard.blueprint.migrate');
                    Route::get('/blueprint/port-presets', [BlueprintStudioController::class, 'portPresets'])->name('laraslice.wizard.blueprint.port-presets');
                    Route::post('/blueprint/port-plan', [BlueprintStudioController::class, 'portPlan'])->name('laraslice.wizard.blueprint.port-plan');
                    Route::post('/blueprint/port-inspect', [BlueprintStudioController::class, 'portInspect'])->name('laraslice.wizard.blueprint.port-inspect');
                    Route::post('/blueprint/port-execute', [BlueprintStudioController::class, 'portExecute'])->name('laraslice.wizard.blueprint.port-execute');

                    Route::get('/port-presets', [BlueprintStudioController::class, 'portPresets'])->name('laraslice.wizard.port-presets');
                    Route::get('/porting', function () {
                        return redirect()->route('laraslice.studio', ['mode' => 'port']);
                    })->name('laraslice.wizard.porting');
                    Route::post('/port-plan', [BlueprintStudioController::class, 'portPlan'])->name('laraslice.wizard.port-plan');
                    Route::post('/port-inspect', [BlueprintStudioController::class, 'portInspect'])->name('laraslice.wizard.port-inspect');
                    Route::post('/port-execute', [BlueprintStudioController::class, 'portExecute'])->name('laraslice.wizard.port-execute');
                    Route::post('/port-analyze-scope', [BlueprintStudioController::class, 'portAnalyzeScope'])->name('laraslice.wizard.port-analyze-scope');
                    Route::post('/port-plan-retain', [BlueprintStudioController::class, 'portPlanRetain'])->name('laraslice.wizard.port-plan-retain');
                    Route::get('/port-plan-latest', [BlueprintStudioController::class, 'portPlanLatest'])->name('laraslice.wizard.port-plan-latest');
                    // User-saved porting presets (analyzed plans)
                    Route::get('/port-saved-presets', [BlueprintStudioController::class, 'listPortPresets'])->name('laraslice.wizard.port-saved-presets.index');
                    Route::post('/port-saved-presets', [BlueprintStudioController::class, 'savePortPreset'])->name('laraslice.wizard.port-saved-presets.store');
                    Route::get('/port-saved-presets/{slug}', [BlueprintStudioController::class, 'loadPortPreset'])->name('laraslice.wizard.port-saved-presets.show');
                    Route::delete('/port-saved-presets/{slug}', [BlueprintStudioController::class, 'deletePortPreset'])->name('laraslice.wizard.port-saved-presets.destroy');
                    // Cached git sources (cloned repositories)
                    Route::get('/port-cached-sources', [BlueprintStudioController::class, 'listCachedSources'])->name('laraslice.wizard.port-cached-sources.index');
                    Route::post('/port-cached-sources/{key}/keep', [BlueprintStudioController::class, 'keepCachedSource'])->name('laraslice.wizard.port-cached-sources.keep');
                    Route::delete('/port-cached-sources/{key}', [BlueprintStudioController::class, 'deleteCachedSource'])->name('laraslice.wizard.port-cached-sources.destroy');
                });

                Route::middleware(["{$studio}:studio.access", "{$studio}:studio.wipe", $guard])->group(function () {
                    Route::post('/audit-logs/prune', [WizardController::class, 'pruneAuditLogs'])->name('laraslice.wizard.audit_logs.prune');
                });
            });
        }

        // Global LaraSlice AI Copilot Routes (always authenticated and permission-checked).
        // The AI settings page itself lives in the Settings slice (settings.ai / settings.ai.save).
        Route::middleware(['web', 'auth', 'throttle:laraslice-ai'])->prefix('laraslice/ai')->group(function () {
            Route::middleware('can:ai.copilot.use')->group(function () {
                Route::post('/chat', [AiChatController::class, 'chat'])->name('laraslice.ai.chat');
                Route::get('/providers', [AiChatController::class, 'providers'])->name('laraslice.ai.providers');
                Route::get('/page-overview', [AiChatController::class, 'pageOverview'])->name('laraslice.ai.page_overview');
                Route::get('/context', [AiChatController::class, 'context'])->name('laraslice.ai.context');
                Route::post('/record-create', [AiChatController::class, 'createRecord'])->name('laraslice.ai.record_create');
            });

            Route::middleware('can:ai.settings.edit')->group(function () {
                Route::post('/config', [AiChatController::class, 'updateConfig'])->name('laraslice.ai.config.update');
                Route::post('/test', [AiChatController::class, 'test'])->name('laraslice.ai.test');
            });
        });

        // 4. Register MCP (Model Context Protocol) endpoint for AI agents. Disabled by default;
        // accepts JSON-RPC over POST only and authenticates with a Sanctum bearer token.
        if (config('laraslice.ai.mcp_server.enabled', false)) {
            Route::middleware(config('laraslice.ai.mcp_server.middleware', ['api', 'auth:sanctum']))
                ->middleware(AuthorizeStudio::class.':studio.access')
                ->post(config('laraslice.ai.mcp_server.route', '/.well-known/mcp'), function (Request $request) {
                    return app(McpServer::class)->handle($request);
                })->name('laraslice.mcp');
        }

        // 5. Discover and Boot All Installed Slices
        if (config('laraslice.auto_discovery', true)) {
            $this->app->make(SliceManager::class)->discover();
        }

        // 6. Share dynamic navigation data with all views for sidebar rendering
        $this->app->booted(function () {
            $manager = $this->app->make(SliceManager::class);
            view()->composer('*', function ($view) use ($manager) {
                if (! $view->offsetExists('laraslice_nav')) {
                    $view->with('laraslice_nav', $manager->getNavigableSlices());
                }
            });
        });

        // 7. Register Native Slice RBAC Gate Bridge.
        //    G3: the Gate consults the same Access policy pipeline
        //    as everything else — the platform grant is evaluated
        //    (with override precedence, step-up and auditing), not
        //    special-cased here.
        Gate::before(function ($user, string $ability) {
            // Deny precedence at the Gate layer too: a per-person
            // revoke must return an explicit false, or Laravel
            // would fall through to the host definition/policy
            // and allow an ability Access denies.
            if (PermissionOverrides::revokes($user, $ability)) {
                return false;
            }
            if (Access::allows($user, $ability)) {
                return true;
            }

            // Null: LaraSlice grants nothing here, so the host's
            // own Gate definitions/policies decide. Deliberately
            // no hasPermission() shortcut — Access already
            // consulted it, so it could only re-allow what Access
            // denied for a revoke or a missing step-up (super
            // roles' hasPermission() is unconditionally true).
            // Re-entry via Access's $user->can() host fallback is
            // answered by Access's per-user+ability guard, which
            // makes this nested call return null so the host
            // definition is evaluated exactly once instead of
            // recursing until the request hangs.
            return null;
        });

        // 8. Register the standard dashboard if the host application
        // doesn't define one: it aggregates the widgets slices
        // declare under ui.dashboard.widgets (S-UI 4, pattern P4).
        $this->app->booted(function () {
            $routes = Route::getRoutes();
            $hasDashboard = $routes->hasNamedRoute('dashboard');
            if (! $hasDashboard) {
                Route::middleware(['web', 'auth'])->get('/dashboard', function () {
                    $manager = app(SliceManager::class);
                    $entries = [];
                    // Iterate EVERY discovered slice, not the
                    // name-keyed active map: twin slices that
                    // share a name (a pilot port beside its
                    // work port) shadow each other in that map,
                    // and the shadowed twin's widgets would
                    // never reach the dashboard.
                    $allSlices = $manager->discoveredSlices();
                    if ($allSlices === []) {
                        $allSlices = $manager->getActiveSlices();
                    }
                    foreach ($allSlices as $slice) {
                        if (isset($slice->active) && ! $slice->active) {
                            continue;
                        }
                        if (empty($slice->raw['ui']['dashboard']['widgets'] ?? [])) {
                            continue;
                        }
                        $routes = ['index' => null, 'show' => null];
                        $routesPath = $slice->getRoutesPath();
                        $webFile = $routesPath ? $routesPath.'/web.php' : null;
                        if ($webFile && is_file($webFile)
                            && preg_match("/Route::prefix\('([^']+)'\)/", (string) file_get_contents($webFile), $m)) {
                            $routes['index'] = '/'.trim($m[1], '/');
                            $routes['show'] = $routes['index'].'/{id}';
                            $routes['punch'] = $routes['index'].'/punch';
                        }
                        $entries[] = [
                            'manifest' => $slice->raw,
                            'model' => $slice->getModelClass(),
                            'routes' => $routes,
                        ];
                    }

                    return view('laraslice::dashboard', [
                        'widgets' => DashboardUi::collect($entries),
                        // Layout kit step 4: the host app chooses
                        // its dashboard composition (standard |
                        // portal) in config/laraslice.php.
                        'composition' => (string) config('laraslice.dashboard.composition', 'standard'),
                    ]);
                })->name('dashboard');
            }

            // The setup checklist page (G1): the destination
            // of the topbar Setup Progress widget. Registered
            // like the dashboard — only when the host defines
            // no 'checklist' route of its own.
            if (! $routes->hasNamedRoute('checklist')) {
                Route::middleware(['web', 'auth'])->get('/checklist', function () {
                    return view('laraslice::checklist');
                })->name('checklist');
            }
        });

        // 9. Bound storage settings drive the filesystem config
        // (closure Item 2): when the app carries the ported
        // file_storage_settings table, its enabled row selects
        // the default disk — the counterpart of the source's
        // FileStorageCustomConfigProvider. Guarded inside
        // SettingsUi; a no-op for apps without the table.
        SettingsUi::applyStorageSettings();
    }

    /**
     * Named rate limiters used by the authentication, MFA and AI routes.
     */
    protected function registerRateLimiters(): void
    {
        // Limits are declared in config('laraslice.rate_limits.*')
        // and read per request; the code defaults below match the
        // shipped config, so a stale published config without the
        // section behaves exactly as before.
        $limit = fn (string $key, int $default): int => max(1, (int) config("laraslice.rate_limits.{$key}", $default));

        RateLimiter::for('laraslice-login', function (Request $request) use ($limit) {
            $identity = strtolower((string) ($request->input('email') ?? $request->input('identifier') ?? ''));

            return [
                Limit::perMinute($limit('login_per_minute', 5))->by('login|'.$identity.'|'.$request->ip()),
                Limit::perMinute($limit('login_ip_per_minute', 20))->by('login-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('laraslice-register', fn (Request $request) => Limit::perMinute($limit('register_per_minute', 3))->by('register|'.$request->ip()));

        RateLimiter::for('laraslice-mfa', function (Request $request) use ($limit) {
            $subject = ($request->hasSession() ? $request->session()->get('mfa_pending_user_id') : null) ?? $request->user()?->getAuthIdentifier() ?? 'guest';

            return [
                Limit::perMinute($limit('mfa_per_minute', 5))->by('mfa|'.$subject),
                Limit::perMinute($limit('mfa_ip_per_minute', 20))->by('mfa-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('laraslice-ai', fn (Request $request) => Limit::perMinute($limit('ai_per_minute', 30))->by('ai|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Generic API ceiling for host API routes (attach via the
        // api middleware group). Keyed by authenticated user so
        // one tenant cannot starve another behind a shared IP.
        RateLimiter::for('laraslice-api', fn (Request $request) => Limit::perMinute($limit('api_per_minute', 60))
            ->by('api|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}

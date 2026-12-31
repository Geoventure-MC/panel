<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminRpcController;
use App\Http\Controllers\AdminModController;
use App\Http\Controllers\AdminSecurityController;
use App\Http\Controllers\AdminServerController;
use App\Http\Controllers\AdminUIController;
use App\Http\Controllers\AdminWhitelistController;
use App\Http\Controllers\AdminLoaderController;
use App\Http\Controllers\AdminIgnoreController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\AdminConfigController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\AdminTwoFactorController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\AdminChangelogController;
use App\Http\Controllers\AdminCommunityModController;
use App\Http\Controllers\AdminLauncherContentController;
use App\Http\Controllers\AdminAchievementController;
use App\Http\Controllers\AdminSeasonController;
use App\Http\Controllers\AdminWonderController;
use App\Http\Controllers\api\WonderController;
use App\Http\Controllers\AdminScheduledEventController;
use App\Http\Controllers\StatusPageController;
use App\Http\Controllers\users\AdminUserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SettingsExportController;
use App\Http\Controllers\AdminAuditController;
use App\Http\Controllers\AdminGameCommandController;
use App\Http\Controllers\AdminBgController;
use App\Http\Controllers\api\ApiController;
use App\Http\Controllers\api\FileController;
use App\Http\Controllers\api\ModController;
use App\Http\Controllers\api\NotificationController;
use App\Http\Controllers\api\ChangelogController;

use App\Http\Controllers\api\LauncherContentController;
use App\Http\Controllers\api\ServerStatusController;
use App\Http\Controllers\api\ServerHistoryController;
use App\Http\Controllers\api\TelemetryController;
use App\Http\Controllers\api\DiagnosticController;
use App\Http\Controllers\AdminDiagnosticController;
use App\Http\Controllers\api\LeaderboardController;
use App\Http\Controllers\api\CollectController;
use App\Http\Controllers\api\FactionController;
use App\Http\Controllers\api\CommunityModController;
use App\Http\Controllers\api\AchievementController;
use App\Http\Controllers\api\AchievementUnlockController;
use App\Http\Controllers\api\SeasonController;
use App\Http\Controllers\api\ScheduledEventController;
use App\Http\Controllers\api\SocialController;
use App\Http\Controllers\Admin\LiveDashboardController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\StatsController;


Auth::routes(['register' => false]);

// 2FA : deuxième étape du login (session '2fa_challenge_user_id' posée par LoginController).
Route::get('/two-factor', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
Route::post('/two-factor', [TwoFactorChallengeController::class, 'verify'])
    ->middleware('throttle:10,1,2fa')->name('two-factor.verify');

// Connexion unique : le panel délègue son authentification au site.
Route::get('/auth/sso/redirect', [\App\Http\Controllers\Auth\SsoLoginController::class, 'redirect'])
    ->middleware('throttle:20,1,ssoredirect')->name('sso.redirect');
Route::get('/auth/sso/callback', [\App\Http\Controllers\Auth\SsoLoginController::class, 'callback'])
    ->middleware('throttle:20,1,ssocallback')->name('sso.callback');

// Routes d'installation
Route::get('/install', [InstallController::class, 'showDatabase'])->name('install.database');
Route::post('/install', [InstallController::class, 'install'])->name('install.store');
Route::get('/install/finish', [InstallController::class, 'finish'])->name('install.finish');

// Redirection de la route racine vers la page de connexion ou admin selon l'état de connexion
Route::get('/', function () {
    $isInstalled = File::exists(storage_path('installed'));
    $hasRealKey = config('app.key') !== \App\Http\Controllers\InstallController::TEMP_KEY;

    // L'application est installée seulement si les DEUX conditions sont vraies
    if (!$isInstalled || !$hasRealKey) {
        return redirect()->route('install.database');
    }

    if (Auth::check()) {
        return redirect()->route('admin.index');
    }
    return redirect()->route('login');
});

// Routes avec le préfixe 'admin' (groupées)
Route::prefix('admin')->middleware(['auth', 'admin', '2fa', 'audit'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('admin.index');

    // Config .env / Azuriom : réservé aux super-admins.
    Route::middleware('superadmin')->group(function () {
        Route::get('/sso', [\App\Http\Controllers\AdminSsoController::class, 'show'])->name('admin.sso');
        Route::post('/sso', [\App\Http\Controllers\AdminSsoController::class, 'update'])->name('admin.sso.update');
        Route::get('/config', [AdminConfigController::class, 'show'])->name('admin.config');
        Route::post('/config', [AdminConfigController::class, 'update'])->name('admin.config.update');
        Route::post('/config/azuriom', [AdminConfigController::class, 'addAzuriom'])->name('admin.config.azuriom.add');
        Route::post('/config/azuriom/{id}/edit', [AdminConfigController::class, 'editAzuriom'])->name('admin.config.azuriom.edit');
        Route::delete('/config/azuriom/{id}', [AdminConfigController::class, 'deleteAzuriom'])->name('admin.config.azuriom.delete');
        Route::post('/config/azuriom/{id}/primary', [AdminConfigController::class, 'setPrimaryAzuriom'])->name('admin.config.azuriom.primary');
    });

    Route::get('/general', [AdminController::class, 'general'])->middleware('superadmin')->name('admin.general');
    Route::post('/general/update', [AdminController::class, 'updateGeneral'])->middleware('superadmin')->name('admin.general.update');
    Route::get('/security', [AdminSecurityController::class, 'show'])->middleware('superadmin')->name('admin.security');
    Route::post('/security/update', [AdminSecurityController::class, 'update'])->middleware('superadmin')->name('admin.security.update');
    Route::post('/maintenance/toggle', [AdminSecurityController::class, 'toggleMaintenance'])->middleware('superadmin')->name('admin.maintenance.toggle');

    Route::get('/server', [AdminServerController::class, 'show'])->middleware('superadmin')->name('admin.server');
    Route::post('/server/set-default', [AdminServerController::class, 'setDefaultServer'])->middleware('superadmin')->name('admin.server.set-default');
    Route::post('/server/sync', [AdminServerController::class, 'sync'])->middleware('superadmin')->name('admin.server.sync');
    Route::post('/server/add', [AdminServerController::class, 'addServer'])->middleware('superadmin')->name('admin.server.add');
    Route::post('/server/{serverId}/edit', [AdminServerController::class, 'editServer'])->middleware('superadmin')->name('admin.server.edit');
    Route::delete('/server/{serverId}', [AdminServerController::class, 'deleteServer'])->middleware('superadmin')->name('admin.server.delete');
    Route::post('/server/{serverId}/icon', [AdminServerController::class, 'updateIcon'])->middleware('superadmin')->name('admin.server.updateIcon');
    Route::delete('/server/{serverId}/icon', [AdminServerController::class, 'deleteIcon'])->middleware('superadmin')->name('admin.server.deleteIcon');
    Route::post('/server/{serverId}/init-folder', [AdminServerController::class, 'initFolder'])->middleware('superadmin')->name('admin.server.init-folder');

    Route::get('/ui', [AdminUIController::class, 'show'])->middleware('superadmin')->name('admin.ui');
    Route::post('/ui/update', [AdminUIController::class, 'update'])->middleware('superadmin')->name('admin.ui.update');

    // UI Studio : apparence du launcher (brouillon, essai sur le canal Test, publication à tous)
    Route::middleware('superadmin')->prefix('ui-studio')->group(function () {
        $c = \App\Http\Controllers\AdminUiStudioController::class;
        Route::get('/', [$c, 'show'])->name('admin.ui-studio');
        Route::post('/save', [$c, 'save'])->name('admin.ui-studio.save');
        Route::post('/publish', [$c, 'publish'])->name('admin.ui-studio.publish');
        Route::post('/reset', [$c, 'reset'])->name('admin.ui-studio.reset');
        Route::post('/image', [$c, 'image'])->name('admin.ui-studio.image');
        Route::get('/version/{id}', [$c, 'version'])->whereNumber('id')->name('admin.ui-studio.version');
    });

    Route::get('/whitelist', [AdminWhitelistController::class, 'index'])->middleware('superadmin')->name('admin.whitelist');
    Route::post('/whitelist', [AdminWhitelistController::class, 'store'])->middleware('superadmin')->name('admin.whitelist.store');
    Route::get('/whitelist/fetch-users', [AdminWhitelistController::class, 'fetchUsers'])->middleware('superadmin')->name('admin.whitelist.fetchUsers');
    Route::get('/whitelist/fetch-roles', [AdminWhitelistController::class, 'fetchRoles'])->middleware('superadmin')->name('admin.whitelist.fetchRoles');
    Route::delete('/whitelist/user/{id}', [AdminWhitelistController::class, 'destroyUser'])->middleware('superadmin')->name('admin.whitelist.destroyUser');
    Route::delete('/whitelist/role/{id}', [AdminWhitelistController::class, 'destroyRole'])->middleware('superadmin')->name('admin.whitelist.destroyRole');

    Route::get('/ignore', [AdminIgnoreController::class, 'index'])->middleware('superadmin')->name('admin.ignore');
    Route::post('/ignore', [AdminIgnoreController::class, 'store'])->middleware('superadmin')->name('admin.ignore.store');
    Route::post('/ignore/folders', [AdminIgnoreController::class, 'sync'])->middleware('superadmin')->name('admin.ignore.sync');
    Route::delete('/ignore/folder/{id}', [AdminIgnoreController::class, 'destroyFolder'])->middleware('superadmin')->name('admin.ignore.destroyFolder');

    Route::get('/mods', [AdminModController::class, 'index'])->middleware('superadmin')->name('admin.mods');
    Route::post('/mods/add', [AdminModController::class, 'addOptionalMod'])->middleware('superadmin')->name('admin.mods.addOptional');
    Route::post('/mods/update', [AdminModController::class, 'updateOptionalMod'])->middleware('superadmin')->name('admin.mods.updateOptional');
    Route::post('/mods/delete/{id}', [AdminModController::class, 'deleteOptionalMod'])->middleware('superadmin')->name('admin.mods.delete');
    Route::get('/mods/{id}', [AdminModController::class, 'getOptionalModDetails'])->middleware('superadmin')->name('admin.mods.getOptionalModDetails');

    Route::get('/loader', [AdminLoaderController::class, 'index'])->middleware('superadmin')->name('admin.loader');
    Route::post('/loader/update', [AdminLoaderController::class, 'update'])->middleware('superadmin')->name('admin.loader.update');
    Route::get('/loader/builds/', [AdminLoaderController::class, 'getForgeBuilds'])->middleware('superadmin')->name('admin.loader.builds');
    Route::get('/loader/neoforge-builds', [AdminLoaderController::class, 'getNeoForgeBuilds'])->middleware('superadmin')->name('admin.loader.neoforge-builds');
    Route::get('/loader/fabric-versions', [AdminLoaderController::class, 'getFabricVersions'])->middleware('superadmin')->name('admin.loader.fabric-versions');

    Route::get('/rpc', [AdminRpcController::class, 'show'])->middleware('superadmin')->name('admin.rpc');
    Route::post('/rpc/update', [AdminRpcController::class, 'update'])->middleware('superadmin')->name('admin.rpc.update');

    // Gestion des utilisateurs : réservé aux super-admins.
    Route::middleware('superadmin')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('admin.users');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('admin.users.create');
        Route::post('/users/add', [AdminUserController::class, 'add'])->name('admin.users.add');
        Route::delete('/users/delete/{id}', [AdminUserController::class, 'delete'])->name('admin.users.delete');
        Route::get('/users/edit/{id}', [AdminUserController::class, 'edit'])->name('admin.users.edit');
        Route::put('/users/update/{id}', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::put('/users/role/{id}', [AdminUserController::class, 'updateRole'])->name('admin.users.role');
        Route::post('/users/two-factor/reset/{id}', [AdminUserController::class, 'resetTwoFactor'])->name('admin.users.two-factor.reset');

        Route::get('/settings/export', [SettingsExportController::class, 'export'])->name('admin.settings.export');
        Route::post('/settings/import', [SettingsExportController::class, 'import'])->name('admin.settings.import');
    });

    Route::get('/bg', [AdminBgController::class, 'index'])->middleware('superadmin')->name('admin.bg');
    Route::post('/bg/update', [AdminBgController::class, 'update'])->middleware('superadmin')->name('admin.bg.update');
    Route::delete('/bg/destroy/{role_id}', [AdminBgController::class, 'destroy'])->middleware('superadmin')->name('admin.bg.destroy');

    // Auto-mise à jour du panel : réservé aux super-admins.
    Route::middleware('superadmin')->group(function () {
        Route::get('/update', [UpdateController::class, 'index'])->name('admin.update');
        Route::post('/update', [UpdateController::class, 'update'])->name('admin.update.run');

        // Versions des composants face à la dernière release GitHub : super-admin (appels sortants, état interne).
        Route::get('/versions', [\App\Http\Controllers\Admin\VersionsController::class, 'index'])->name('admin.versions');
        Route::post('/versions/refresh', [\App\Http\Controllers\Admin\VersionsController::class, 'refresh'])
            ->middleware('throttle:6,1,versionsrefresh')->name('admin.versions.refresh');
    });

    Route::get('/two-factor', [AdminTwoFactorController::class, 'index'])->name('admin.two-factor.index');
    Route::post('/two-factor/begin', [AdminTwoFactorController::class, 'begin'])->name('admin.two-factor.begin');
    Route::post('/two-factor/confirm', [AdminTwoFactorController::class, 'confirm'])->name('admin.two-factor.confirm');
    Route::post('/two-factor/cancel', [AdminTwoFactorController::class, 'cancel'])->name('admin.two-factor.cancel');
    Route::post('/two-factor/disable', [AdminTwoFactorController::class, 'disable'])->name('admin.two-factor.disable');
    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('admin.notifications');
    Route::post('/notifications', [AdminNotificationController::class, 'store'])->name('admin.notifications.store');
    Route::patch('/notifications/{notification}/toggle', [AdminNotificationController::class, 'toggle'])->name('admin.notifications.toggle');
    Route::delete('/notifications/{notification}', [AdminNotificationController::class, 'destroy'])->name('admin.notifications.destroy');

    // Amis et groupes du launcher : interrupteur et messages signalés.
    Route::get('/social', [\App\Http\Controllers\Admin\SocialController::class, 'index'])->name('admin.social');
    Route::patch('/social/toggle', [\App\Http\Controllers\Admin\SocialController::class, 'toggle'])->middleware('superadmin')->name('admin.social.toggle');
    Route::patch('/social/reports/{report}', [\App\Http\Controllers\Admin\SocialController::class, 'close'])->name('admin.social.close');
    Route::get('/game-events', [\App\Http\Controllers\AdminGameEventController::class, 'index'])->middleware('superadmin')->name('admin.game-events');
    Route::put('/game-events/{event}', [\App\Http\Controllers\AdminGameEventController::class, 'update'])->middleware('superadmin')->name('admin.game-events.update');

    Route::get('/changelog', [AdminChangelogController::class, 'index'])->name('admin.changelog');
    Route::post('/changelog', [AdminChangelogController::class, 'store'])->name('admin.changelog.store');
    Route::put('/changelog/{changelog}', [AdminChangelogController::class, 'update'])->name('admin.changelog.update');
    Route::patch('/changelog/{changelog}/toggle', [AdminChangelogController::class, 'toggle'])->name('admin.changelog.toggle');
    Route::delete('/changelog/{changelog}', [AdminChangelogController::class, 'destroy'])->name('admin.changelog.destroy');

    Route::get('/community-mods', [AdminCommunityModController::class, 'index'])->name('admin.community-mods');
    Route::post('/community-mods', [AdminCommunityModController::class, 'store'])->name('admin.community-mods.store');
    Route::put('/community-mods/{mod}', [AdminCommunityModController::class, 'update'])->name('admin.community-mods.update');
    Route::patch('/community-mods/{mod}/toggle', [AdminCommunityModController::class, 'toggle'])->name('admin.community-mods.toggle');
    Route::delete('/community-mods/{mod}', [AdminCommunityModController::class, 'destroy'])->name('admin.community-mods.destroy');

    Route::get('/achievements', [AdminAchievementController::class, 'index'])->name('admin.achievements');
    Route::post('/achievements', [AdminAchievementController::class, 'store'])->name('admin.achievements.store');
    Route::put('/achievements/{achievement}', [AdminAchievementController::class, 'update'])->name('admin.achievements.update');
    Route::patch('/achievements/{achievement}/toggle', [AdminAchievementController::class, 'toggle'])->name('admin.achievements.toggle');
    Route::delete('/achievements/{achievement}', [AdminAchievementController::class, 'destroy'])->name('admin.achievements.destroy');

    Route::get('/seasons', [AdminSeasonController::class, 'index'])->name('admin.seasons');

    Route::get('/wonder', [AdminWonderController::class, 'index'])->name('admin.wonder');
    Route::post('/wonder', [AdminWonderController::class, 'store'])->middleware('superadmin')->name('admin.wonder.store');
    Route::put('/wonder/{edition}', [AdminWonderController::class, 'update'])->middleware('superadmin')->name('admin.wonder.update');
    Route::delete('/wonder/{edition}', [AdminWonderController::class, 'destroy'])->middleware('superadmin')->name('admin.wonder.destroy');
    Route::post('/wonder/{edition}/sync', [AdminWonderController::class, 'sync'])->middleware('superadmin')->name('admin.wonder.sync');
    Route::post('/wonder/{edition}/publish', [AdminWonderController::class, 'publish'])->middleware('superadmin')->name('admin.wonder.publish');
    Route::post('/wonder/{edition}/teams', [AdminWonderController::class, 'storeTeam'])->middleware('superadmin')->name('admin.wonder.teams.store');
    Route::put('/wonder/teams/{team}', [AdminWonderController::class, 'updateTeam'])->middleware('superadmin')->name('admin.wonder.teams.update');
    Route::delete('/wonder/teams/{team}', [AdminWonderController::class, 'destroyTeam'])->middleware('superadmin')->name('admin.wonder.teams.destroy');
    Route::post('/wonder/teams/{team}/scores', [AdminWonderController::class, 'score'])->middleware('superadmin')->name('admin.wonder.scores.store');
    Route::delete('/wonder/scores/{score}', [AdminWonderController::class, 'destroyScore'])->middleware('superadmin')->name('admin.wonder.scores.destroy');

    Route::get('/scheduled-events', [AdminScheduledEventController::class, 'index'])->name('admin.scheduled-events');
    Route::post('/scheduled-events', [AdminScheduledEventController::class, 'store'])->middleware('superadmin')->name('admin.scheduled-events.store');
    Route::patch('/scheduled-events/{event}/cancel', [AdminScheduledEventController::class, 'cancel'])->middleware('superadmin')->name('admin.scheduled-events.cancel');
    Route::delete('/scheduled-events/{event}', [AdminScheduledEventController::class, 'destroy'])->middleware('superadmin')->name('admin.scheduled-events.destroy');

    Route::get('/audit', [AdminAuditController::class, 'index'])->name('admin.audit.index');
    Route::get('/audit/export.csv', [AdminAuditController::class, 'export'])
        ->middleware('throttle:10,1,auditexport')->name('admin.audit.export');

    // API MCP (pilotage à distance par Claude) : clés, activation, journal des appels. Super-admin uniquement.
    Route::middleware('superadmin')->group(function () {
        Route::get('/mcp', [\App\Http\Controllers\AdminMcpController::class, 'index'])->name('admin.mcp');
        Route::post('/mcp/settings', [\App\Http\Controllers\AdminMcpController::class, 'toggle'])->name('admin.mcp.settings');
        Route::post('/mcp/keys', [\App\Http\Controllers\AdminMcpController::class, 'store'])->name('admin.mcp.keys.store');
        Route::delete('/mcp/keys/{key}', [\App\Http\Controllers\AdminMcpController::class, 'revoke'])->name('admin.mcp.keys.revoke');
    });
    Route::get('/game-commands', [AdminGameCommandController::class, 'index'])->middleware('superadmin')->name('admin.game-commands');
    Route::post('/game-commands', [AdminGameCommandController::class, 'store'])->middleware('superadmin')->name('admin.game-commands.store');

    Route::get('/stats', [StatsController::class, 'index'])->name('admin.stats');
    Route::get('/diagnostics', [AdminDiagnosticController::class, 'index'])->name('admin.diagnostics');
    Route::get('/diagnostics/{diagnostic}', [AdminDiagnosticController::class, 'show'])->name('admin.diagnostics.show');
    Route::get('/diagnostics/{diagnostic}/download', [AdminDiagnosticController::class, 'download'])->name('admin.diagnostics.download');
    Route::patch('/diagnostics/{diagnostic}/toggle', [AdminDiagnosticController::class, 'toggle'])->name('admin.diagnostics.toggle');
    Route::delete('/diagnostics/{diagnostic}', [AdminDiagnosticController::class, 'destroy'])->name('admin.diagnostics.destroy');
    Route::get('/stats/export.csv', [StatsController::class, 'export'])->name('admin.stats.export');

    Route::get('/monitor', [\App\Http\Controllers\AdminMonitorController::class, 'index'])->name('admin.monitor');
    Route::put('/monitor', [\App\Http\Controllers\AdminMonitorController::class, 'update'])->middleware('superadmin')->name('admin.monitor.update');
    Route::post('/monitor/test', [\App\Http\Controllers\AdminMonitorController::class, 'test'])->middleware(['throttle:5,1,monitortest', 'superadmin'])->name('admin.monitor.test');

    Route::get('/dashboard/live', [LiveDashboardController::class, 'index'])->name('admin.dashboard.live');
    Route::get('/dashboard/feed', [LiveDashboardController::class, 'feed'])->name('admin.dashboard.feed');

    Route::get('/launcher-content', [AdminLauncherContentController::class, 'index'])->name('admin.launcher-content');
    Route::post('/launcher-content', [AdminLauncherContentController::class, 'store'])->name('admin.launcher-content.store');
    Route::put('/launcher-content/{item}', [AdminLauncherContentController::class, 'update'])->name('admin.launcher-content.update');
    Route::patch('/launcher-content/{item}/toggle', [AdminLauncherContentController::class, 'toggle'])->name('admin.launcher-content.toggle');
    Route::delete('/launcher-content/{item}', [AdminLauncherContentController::class, 'destroy'])->name('admin.launcher-content.destroy');

    // Geoventure Analytics : pages d'analyse lues dans la base du jeu (gf_metrics / gf_events).
    Route::prefix('analytics')->name('admin.analytics.')->group(function () {
        $c = \App\Http\Controllers\Admin\AnalyticsController::class;
        Route::get('/', [$c, 'overview'])->name('overview');
        Route::get('/countries', [$c, 'countries'])->name('countries');
        Route::get('/countries/{country}', [$c, 'country'])->name('country');
        Route::get('/research', [$c, 'research'])->name('research');
        Route::get('/oil', [$c, 'oil'])->name('oil');
        Route::get('/economy', [$c, 'economy'])->name('economy');
        Route::get('/ecology', [$c, 'ecology'])->name('ecology');
        Route::get('/players', [$c, 'players'])->name('players');
        Route::get('/events', [$c, 'events'])->name('events');
        Route::get('/events/export.csv', [$c, 'export'])->name('events.export');
        Route::get('/war', [$c, 'war'])->name('war');
        Route::get('/usage', [$c, 'usage'])->name('usage');
        $x = \App\Http\Controllers\Admin\AnalyticsAdvancedController::class;
        foreach (['health', 'peak', 'compare', 'territories', 'diplomacy', 'logistics', 'conflicts', 'retention', 'rankings', 'achievements'] as $page) {
            Route::get('/' . $page, [$x, $page])->name($page);
        }
        Route::get('/data', [$c, 'data'])->middleware('throttle:600,1,analytics')->name('data');
    });

    // Modération : sanctions et signalements lus (lecture seule) dans la base du jeu (gf_sanctions / gf_reports).
    Route::prefix('moderation')->name('admin.moderation.')->middleware('throttle:240,1,moderation')->group(function () {
        $m = \App\Http\Controllers\Admin\ModerationController::class;
        Route::get('/', [$m, 'index'])->name('index');
        Route::get('/sanctions', [$m, 'sanctions'])->name('sanctions');
        Route::get('/sanctions/{id}', [$m, 'sanction'])->whereNumber('id')->name('sanction');
        Route::get('/reports', [$m, 'reports'])->name('reports');
        Route::get('/reports/{id}', [$m, 'report'])->whereNumber('id')->name('report');
        Route::get('/search', [$m, 'search'])->name('search');
        Route::get('/players/{player}', [$m, 'player'])->where('player', '[A-Za-z0-9_.\-]{1,36}')->name('player');
        Route::middleware('superadmin')->get('/export.csv', [$m, 'export'])->name('export');
    });
});

// Routes sans le préfixe 'admin'

Route::get('/file-manager', function () {
    return view('admin.file-manager');
})->name('admin.file-manager')->middleware(['auth', 'admin', '2fa', 'superadmin']);

// Préfixes distincts : sans eux, tous les `throttle:N,1` partagent le MÊME compteur (clé = IP),
// donc 30 appels /utils/* suffisaient à faire répondre 429 à /utils/telemetry (limite 30).
Route::prefix('utils')->middleware(['throttle:120,1,utils'])->group(function () {
    Route::get('/api', [ApiController::class, 'getOptions']);
    Route::get('/mods', [ModController::class, 'getMods']);
    Route::get('/notifications', [NotificationController::class, 'getNotifications']);
    Route::get('/changelog', [ChangelogController::class, 'getChangelog']);
    Route::get('/servers-status', [ServerStatusController::class, 'getServersStatus']);
    Route::get('/servers-history', [ServerHistoryController::class, 'getHistory']);
    Route::post('/telemetry', [TelemetryController::class, 'store'])->middleware('throttle:30,1,telemetry');
    // Rapports « Diagnostic › Envoyer à l'équipe » du launcher (taille et nombre limités dans le contrôleur).
    Route::post('/diagnostic', [DiagnosticController::class, 'store'])->middleware('throttle:3,1,diagnostic');
    Route::get('/leaderboards', [LeaderboardController::class, 'getLeaderboards']);
    Route::get('/collecte', [CollectController::class, 'getCollecte']);
    Route::get('/factions', [FactionController::class, 'getFactions']);
    Route::get('/community-mods', [CommunityModController::class, 'getCommunityMods']);
    Route::get('/launcher-content', [LauncherContentController::class, 'getLauncherContent']);
    Route::get('/achievements', [AchievementController::class, 'getAchievements']);
    Route::get('/achievements/progress', [AchievementUnlockController::class, 'progress']);
    Route::post('/achievements/unlock', [AchievementUnlockController::class, 'store']);
    Route::get('/seasons', [SeasonController::class, 'index']);
    Route::get('/wonder', [WonderController::class, 'index']);
    Route::get('/game-events', [\App\Http\Controllers\api\GameEventController::class, 'index']);
    Route::post('/seasons/sync', [SeasonController::class, 'sync'])->middleware('throttle:60,1,seasonsync');
    Route::get('/scheduled-events', [ScheduledEventController::class, 'index']);
    Route::post('/scheduled-events/claim', [ScheduledEventController::class, 'claim']);
});
// Disponibilité publique : compteur de throttle PROPRE (le tableau de bord /joueurs l'appelle à chaque chargement).
Route::get('/utils/uptime', [\App\Http\Controllers\api\UptimeController::class, 'index'])->middleware('throttle:60,1,uptime');

// Système social Nexus (amis, présence multi-instances, groupes/party, messagerie) — authentifié par jeton Azuriom.
// Sans le groupe « web » : le launcher ne garde pas de cookie, chaque appel créerait une session.
Route::prefix('utils/social')->withoutMiddleware('web')->middleware(['social.auth'])->group(function () {
    Route::post('/heartbeat', [SocialController::class, 'heartbeat'])->middleware('throttle:120,1,social_hb');
    Route::get('/search', [SocialController::class, 'search'])->middleware('throttle:60,1,social_search');

    Route::post('/friends/request', [SocialController::class, 'sendFriendRequest'])->middleware('throttle:30,1,social_friend');
    Route::post('/friends/{friendship}/accept', [SocialController::class, 'acceptFriendRequest'])->whereNumber('friendship')->middleware('throttle:30,1,social_friend');
    Route::post('/friends/{friendship}/decline', [SocialController::class, 'declineFriendRequest'])->whereNumber('friendship')->middleware('throttle:30,1,social_friend');
    Route::delete('/friends/{profile}', [SocialController::class, 'removeFriend'])->whereNumber('profile')->middleware('throttle:30,1,social_friend');
    Route::post('/friends/block', [SocialController::class, 'blockUser'])->middleware('throttle:30,1,social_friend');
    Route::delete('/friends/block/{profile}', [SocialController::class, 'unblockUser'])->whereNumber('profile')->middleware('throttle:30,1,social_friend');

    Route::post('/parties', [SocialController::class, 'createParty'])->middleware('throttle:20,1,social_party');
    Route::post('/parties/join-code', [SocialController::class, 'joinPartyByCode'])->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/invite', [SocialController::class, 'inviteToParty'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/accept', [SocialController::class, 'acceptPartyInvite'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/decline', [SocialController::class, 'declinePartyInvite'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/leave', [SocialController::class, 'leaveParty'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/kick', [SocialController::class, 'kickFromParty'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/transfer', [SocialController::class, 'transferPartyLeader'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/instance', [SocialController::class, 'updateParty'])->whereNumber('party')->middleware('throttle:30,1,social_party');
    Route::post('/parties/{party}/launch', [SocialController::class, 'launchParty'])->whereNumber('party')->middleware('throttle:15,1,social_party');

    Route::get('/messages', [SocialController::class, 'getMessages'])->middleware('throttle:120,1,social_msg_read');
    Route::post('/messages', [SocialController::class, 'sendMessage'])->middleware('throttle:60,1,social_msg_send');
    Route::post('/messages/{message}/report', [SocialController::class, 'reportMessage'])->whereNumber('message')->middleware('throttle:10,1,social_report');
});
Route::get('/data', [FileController::class, 'getFiles'])->middleware('throttle:120,1,data');
Route::get('/api/centralcorp/community-mods', [CommunityModController::class, 'getCommunityMods']);
Route::post('/api/geoventure/season-archive', [SeasonController::class, 'sync'])->middleware('throttle:60,1,seasonarchive');
Route::get('/api-schema.json', fn() => response()->json(['schemaVersion' => '1.0.0'], 200, [], JSON_UNESCAPED_SLASHES));

// Page de statut publique (partageable), lecture cache uniquement.
Route::get('/status', [StatusPageController::class, 'index'])->name('status')->middleware('throttle:60,1,status');

// Tableau de bord public des joueurs (lecture seule, sans auth).
Route::middleware('throttle:60,1,joueurs')->group(function () {
    Route::get('/joueurs', [\App\Http\Controllers\PlayerDashboardController::class, 'index'])->name('players.index');
    Route::get('/dashboard', fn () => redirect()->route('players.index', request()->query(), 301));
    Route::get('/joueurs/{pseudo}', [\App\Http\Controllers\PlayerDashboardController::class, 'player'])->where('pseudo', '.+')->name('players.show');
});

Route::get('lang/{locale}', [App\Http\Controllers\LanguageController::class, 'switch'])->name('lang.switch');

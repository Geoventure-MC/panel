<?php

namespace App\Services\Mcp\Tools;

use App\Models\OptionsGeneral;
use App\Models\OptionsLoader;
use App\Models\OptionsNotification;
use App\Models\OptionsRPC;
use App\Models\OptionsSecurity;
use App\Models\OptionsServer;
use App\Models\OptionsUI;
use App\Models\User;
use App\Services\Mcp\McpContext;
use App\Services\Mcp\McpTool;
use App\Services\Mcp\McpToolError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Outils d'ADMINISTRATION (portée admin, confirm=true obligatoire). */
class AdminTools
{
    private const LOADERS = ['forge', 'neoForge', 'fabric', 'vanilla'];

    /** Clés modifiables par section : règle de validation. Tout le reste est refusé. */
    private static function optionRules(): array
    {
        return [
            'general' => [
                'mods_enabled' => 'boolean', 'file_verification' => 'boolean', 'embedded_java' => 'boolean',
                'game_folder_name' => ['string', 'min:1', 'max:100', 'regex:/^[A-Za-z0-9_. \-]+$/'],
                'email_verified' => 'boolean', 'role_display' => 'integer|min:0|max:10', 'money_display' => 'integer|min:0|max:10',
                'min_ram' => 'integer|min:512|max:65536', 'max_ram' => 'integer|min:512|max:65536',
                'map_url' => 'nullable|string|url|max:255|starts_with:http://,https://',
            ],
            'loader' => [
                'minecraft_version' => ['string', 'regex:/^\d+\.\d+(\.\d+)?$/'],
                'loader_activation' => 'boolean',
                'loader_type' => [Rule::in(self::LOADERS)],
                'loader_forge_version' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
                'loader_build_version' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
            ],
            'ui' => [
                'alert_activation' => 'boolean', 'alert_scroll' => 'boolean', 'alert_msg' => 'string|min:1|max:255',
                'video_activation' => 'boolean', 'video_url' => 'string|url|max:255|starts_with:http://,https://',
                'splash' => 'string|min:1|max:255', 'splash_author' => 'string|min:1|max:255',
                'accent_color' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            ],
            'rpc' => [
                'rpc_activation' => 'boolean', 'rpc_details' => 'string|min:1|max:255', 'rpc_state' => 'string|min:1|max:255',
                'rpc_large_image' => 'nullable|string|max:255', 'rpc_large_text' => 'string|min:1|max:255',
                'rpc_small_image' => 'nullable|string|max:255', 'rpc_small_text' => 'string|min:1|max:255',
                'rpc_button1' => 'nullable|string|max:50', 'rpc_button1_url' => 'nullable|url|max:200|starts_with:http://,https://',
                'rpc_button2' => 'nullable|string|max:50', 'rpc_button2_url' => 'nullable|url|max:200|starts_with:http://,https://',
            ],
            'security' => ['whitelist' => 'boolean'],
        ];
    }

    private const MODELS = [
        'general' => OptionsGeneral::class, 'loader' => OptionsLoader::class, 'ui' => OptionsUI::class,
        'rpc' => OptionsRPC::class, 'security' => OptionsSecurity::class,
    ];

    /** Action « critique » relayée à Discord par section. */
    private const DISCORD = ['loader' => 'loader.update', 'security' => 'security.update'];

    public static function all(): array
    {
        $allowedKeys = array_map('array_keys', self::optionRules());

        return [
            McpTool::make('option_set', 'admin',
                'Modifie UN réglage non sensible. Clés autorisées — general : ' . implode(', ', $allowedKeys['general'])
                . ' ; loader : ' . implode(', ', $allowedKeys['loader']) . ' ; ui : ' . implode(', ', $allowedKeys['ui'])
                . ' ; rpc : ' . implode(', ', $allowedKeys['rpc']) . ' ; security : whitelist. '
                . 'Les secrets (clé API, webhook, SSO, identifiants) sont refusés. Pour la maintenance, utiliser maintenance_set.',
                [
                    'section' => ['type' => 'string', 'enum' => array_keys(self::MODELS)],
                    'key' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Nom du champ (voir la liste ci-dessus).'],
                    'value' => ['type' => ['string', 'integer', 'boolean', 'null'], 'description' => 'Nouvelle valeur (booléen, entier ou texte selon le champ).'],
                ], ['section', 'key', 'value'],
                ['section' => 'required|in:' . implode(',', array_keys(self::MODELS)), 'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/']],
                fn (array $a, McpContext $ctx) => self::optionSet($a, $ctx)),

            McpTool::make('server_instance_upsert', 'admin',
                'Crée ou modifie un serveur / une instance du launcher (nom, adresse, slug d\'instance, version Minecraft, loader, dossier du modpack, couleur). '
                . 'Sans server_id : création (server_name, server_ip, server_port obligatoires). Avec server_id : seuls les champs fournis changent. Pas de suppression ni d\'icône.',
                [
                    'server_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant existant (modification).'],
                    'server_name' => ['type' => 'string', 'maxLength' => 255],
                    'server_ip' => ['type' => 'string', 'maxLength' => 253, 'description' => 'Nom d\'hôte ou IPv4 (sans schéma ni port).'],
                    'server_port' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535],
                    'instance_slug' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Slug [a-z0-9_-] envoyé par le launcher (?instance=).'],
                    'type' => ['type' => 'string', 'maxLength' => 32],
                    'minecraft_version' => ['type' => 'string', 'maxLength' => 32],
                    'loader_type' => ['type' => 'string', 'enum' => self::LOADERS],
                    'loader_build_version' => ['type' => 'string', 'maxLength' => 64],
                    'loader_activation' => ['type' => 'boolean'],
                    'data_folder' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Sous-dossier du modpack [a-z0-9_-].'],
                    'theme_color' => ['type' => 'string', 'description' => 'Couleur #rrggbb.'],
                    'channel' => ['type' => 'string', 'enum' => ['stable', 'test', 'both'], 'description' => 'Canal disponible (stable, test, both).'],
                    'allowed_roles' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Grades Azuriom autorisés pour Stable (CSV, vide = tous).'],
                    'test_roles' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Grades Azuriom autorisés pour Test (CSV).'],
                    'test_ip' => ['type' => 'string', 'maxLength' => 253, 'description' => 'Hôte ou IPv4 du serveur Test (optionnel).'],
                    'test_port' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'description' => 'Port du serveur Test (optionnel).'],
                    'test_data_folder' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Sous-dossier modpack du canal Test [a-z0-9_-].'],
                    'test_minecraft_version' => ['type' => 'string', 'maxLength' => 32, 'description' => 'Version Minecraft du canal Test, avec test_loader_type et test_loader_build_version (vide = comme Stable).'],
                    'test_loader_type' => ['type' => 'string', 'enum' => ['forge', 'neoForge', 'fabric'], 'description' => 'Loader du canal Test.'],
                    'test_loader_build_version' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Build du loader du canal Test.'],
                ], [],
                [
                    'server_id' => 'sometimes|integer|min:1',
                    'server_name' => 'sometimes|string|min:1|max:255',
                    'server_ip' => ['sometimes', 'string', 'max:253', 'regex:/^[A-Za-z0-9.\-]+$/'],
                    'server_port' => 'sometimes|integer|min:1|max:65535',
                    'instance_slug' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
                    'type' => ['sometimes', 'string', 'max:32', 'regex:/^[A-Za-z0-9_\-]+$/'],
                    'minecraft_version' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9._\-]+$/'],
                    'loader_type' => ['sometimes', 'nullable', Rule::in(self::LOADERS)],
                    'loader_build_version' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
                    'loader_activation' => 'sometimes|nullable|boolean',
                    'data_folder' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
                    'theme_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                    'channel' => 'sometimes|nullable|in:stable,test,both',
                    'allowed_roles' => 'sometimes|nullable|string|max:500',
                    'test_roles' => 'sometimes|nullable|string|max:500',
                    'test_ip' => ['sometimes', 'nullable', 'string', 'max:253', 'regex:/^[A-Za-z0-9.\-]+$/'],
                    'test_port' => 'sometimes|nullable|integer|min:1|max:65535',
                    'test_data_folder' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
                    'test_minecraft_version' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9._\-]+$/'],
                    'test_loader_type' => ['sometimes', 'nullable', Rule::in(['forge', 'neoForge', 'fabric'])],
                    'test_loader_build_version' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
                ],
                fn (array $a, McpContext $ctx) => self::serverUpsert($a, $ctx)),

            McpTool::make('user_role_set', 'admin',
                'Change le rôle d\'un compte du panel. Rétrogradation vers « moderator » uniquement : l\'élévation à « superadmin » est REFUSÉE par MCP, '
                . 'comme la rétrogradation du dernier superadmin.',
                [
                    'user_id' => ['type' => 'integer', 'minimum' => 1],
                    'role' => ['type' => 'string', 'enum' => ['moderator', 'superadmin'], 'description' => 'Seul « moderator » est accepté.'],
                ], ['user_id', 'role'],
                ['user_id' => 'required|integer|min:1', 'role' => 'required|in:moderator,superadmin'],
                function (array $a, McpContext $ctx) {
                    if ($a['role'] === 'superadmin') {
                        throw new McpToolError('Élévation à superadmin interdite par MCP : à faire depuis le panel, connecté.');
                    }
                    $u = User::find($a['user_id']) ?? throw new McpToolError('Compte introuvable.');
                    if ($u->role === 'moderator') {
                        return ['id' => $u->id, 'name' => $u->name, 'role' => 'moderator', 'changed' => false];
                    }
                    $isSuper = $u->isSuperAdmin();
                    if ($isSuper && User::where('is_admin', true)->where(fn ($q) => $q->whereNull('role')->orWhere('role', '!=', 'moderator'))->count() <= 1) {
                        throw new McpToolError('Refusé : dernier superadmin du panel.');
                    }
                    $before = $u->role ?: 'admin';
                    $u->update(['role' => 'moderator', 'is_admin' => true]);
                    $ctx->audit('user.role.update', $u, ['role' => $before], ['role' => 'moderator']);

                    return ['id' => $u->id, 'name' => $u->name, 'role' => 'moderator', 'changed' => true];
                }, true),

            McpTool::make('game_event_create', 'admin',
                'Crée un NOUVEAU mode/événement de jeu poussé par le panel (slug minuscule unique). Il apparaît dans GET /utils/game-events ; à l\'ouverture/fin le plugin joue settings.on_open / settings.on_end (commandes console autorisées) et annonce le mode. Ensuite l\'ajuster avec game_event_set.',
                [
                    'slug' => ['type' => 'string', 'maxLength' => 32, 'description' => 'a-z, 0-9, _ ou - (ex. noel, double_xp).'],
                    'name' => ['type' => 'string', 'maxLength' => 60],
                    'enabled' => ['type' => 'boolean'],
                    'opens_at' => ['type' => 'string', 'description' => 'ISO 8601 (sans fuseau = Paris).'],
                    'ends_at' => ['type' => 'string'],
                    'announce' => ['type' => 'boolean'],
                    'settings' => ['type' => 'object', 'additionalProperties' => true],
                ], ['slug', 'name'],
                [
                    'slug' => 'required|string|max:32|regex:/^[a-z0-9_-]+$/',
                    'name' => 'required|string|min:1|max:60',
                    'enabled' => 'sometimes|boolean', 'announce' => 'sometimes|boolean',
                    'opens_at' => 'sometimes|nullable|date', 'ends_at' => 'sometimes|nullable|date',
                    'settings' => 'sometimes|array',
                ],
                function (array $a, McpContext $ctx) {
                    if (\App\Models\GameEvent::where('slug', $a['slug'])->exists()) {
                        throw new McpToolError('Ce slug existe déjà (utiliser game_event_set).');
                    }
                    $tz = 'Europe/Paris';
                    $o = ! empty($a['opens_at']) ? \Illuminate\Support\Carbon::parse($a['opens_at'], $tz)->utc() : null;
                    $e = ! empty($a['ends_at']) ? \Illuminate\Support\Carbon::parse($a['ends_at'], $tz)->utc() : null;
                    if ($o && $e && $e->lte($o)) {
                        throw new McpToolError('ends_at doit être après opens_at.');
                    }
                    $ev = \App\Models\GameEvent::create([
                        'slug' => $a['slug'], 'name' => $a['name'], 'enabled' => (bool) ($a['enabled'] ?? false),
                        'announce' => (bool) ($a['announce'] ?? true), 'opens_at' => $o, 'ends_at' => $e,
                        'settings' => \App\Models\GameEvent::cleanSettings($a['slug'], $a['settings'] ?? []),
                    ]);
                    $ev->syncNotification();
                    $ctx->audit('game_event.create', $ev, [], $ev->only(['slug', 'name', 'enabled', 'opens_at', 'ends_at', 'settings']));

                    return $ev->toPublic();
                }),

            McpTool::make('game_event_delete', 'admin',
                'Supprime un mode/événement de jeu créé via le panel (irréversible ; « halloween » est protégé) et retire son annonce.',
                ['slug' => ['type' => 'string', 'maxLength' => 32]], ['slug'],
                ['slug' => 'required|string|max:32|regex:/^[a-z0-9_-]+$/'],
                function (array $a, McpContext $ctx) {
                    if ($a['slug'] === 'halloween') {
                        throw new McpToolError('Halloween est protégé : le désactiver avec game_event_set.');
                    }
                    $ev = \App\Models\GameEvent::where('slug', $a['slug'])->first() ?? throw new McpToolError('Événement introuvable.');
                    $ctx->audit('game_event.delete', $ev, $ev->only(['slug', 'name', 'enabled', 'opens_at', 'ends_at', 'settings']));
                    if ($ev->notification_id) {
                        OptionsNotification::find($ev->notification_id)?->delete();
                    }
                    $ev->delete();

                    return ['deleted' => true, 'slug' => $a['slug']];
                }, true),

            McpTool::make('modpack_publish_jar', 'admin',
                'Publie un mod (.jar) dans le modpack du launcher : télécharge l\'URL (https, github.com / objects.githubusercontent.com), remplace les anciennes versions du même mod (mises de côté hors modpack) et invalide le manifeste /data. Les joueurs reçoivent la mise à jour au prochain lancement. Option notify = annonce dans le launcher.',
                [
                    'url' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'URL https du jar (lien signé GitHub accepté).'],
                    'instance' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Slug d\'instance (dossier data/<slug>/) ; vide = modpack racine.'],
                    'subfolder' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Sous-dossier du modpack (défaut « mods »).'],
                    'filename' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Nom du fichier (défaut : celui de l\'URL).'],
                    'replace_prefix' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Préfixe des anciens jars à retirer (défaut : déduit du nom, ex. geomods).'],
                    'notify' => ['type' => 'string', 'maxLength' => 300, 'description' => 'Message d\'annonce launcher (optionnel).'],
                    'sha256' => ['type' => 'string', 'maxLength' => 64, 'description' => 'sha256 attendu du jar (obligatoire pour cdn.modrinth.com, vérifié avant publication).'],
                ], ['url'],
                [
                    'url' => 'required|string|max:1000',
                    'instance' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
                    'subfolder' => ['sometimes', 'nullable', 'string', 'max:64'],
                    'filename' => 'sometimes|nullable|string|max:120',
                    'replace_prefix' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._+]+$/'],
                    'notify' => 'sometimes|nullable|string|max:300',
                    'sha256' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
                ],
                function (array $a, McpContext $ctx) {
                    try {
                        $r = \App\Services\ModpackPublisher::publish($a['url'], $a['instance'] ?? null, $a['subfolder'] ?? 'mods', $a['filename'] ?? null, $a['replace_prefix'] ?? null, $a['sha256'] ?? null);
                    } catch (\RuntimeException $e) {
                        throw new McpToolError($e->getMessage());
                    }
                    if (! empty($a['notify'])) {
                        $n = OptionsNotification::create(['type' => 'info', 'message' => $a['notify'], 'active' => true, 'expires_at' => now()->addDays(3)]);
                        $r['notification_id'] = $n->id;
                    }
                    $ctx->audit('modpack.publish', null, [], ['instance' => $a['instance'] ?? null] + $r);

                    return $r;
                }),

            McpTool::make('versions_report_set', 'admin',
                'Enregistre la version EN PLACE de composants que le panel ne peut pas lire lui-même (plugins du serveur de jeu, plugins du site), pour la page Admin → Versions. Appelé par le déploiement. Seules les clés connues et les versions de forme 1.2.3 sont gardées ; les autres composants déjà relevés sont conservés.',
                [
                    'versions' => ['type' => 'object', 'description' => 'Clé → version, ex. {"geofactions": "2.38.0", "geovigie": "0.1.5"}. Clés : ' . implode(', ', \App\Services\VersionDashboard::reportedKeys()) . '.',
                        'additionalProperties' => ['type' => 'string', 'maxLength' => 40]],
                ], ['versions'],
                ['versions' => 'required|array|min:1|max:20'],
                function (array $a, McpContext $ctx) {
                    try {
                        $r = \App\Services\VersionDashboard::writeReported($a['versions']);
                    } catch (\RuntimeException $e) {
                        throw new McpToolError($e->getMessage());
                    }
                    if ($r['written'] === []) {
                        throw new McpToolError('Aucune version gardée (clés ou versions invalides : ' . implode(', ', $r['refused']) . ').');
                    }
                    $ctx->audit('versions.report', null, [], $r);

                    return $r;
                }),

            McpTool::make('modpack_rollback', 'admin',
                'Annule la dernière publication d\'un mod : remet la version précédente (dernière sauvegarde du même préfixe, ex. « geomods ») et met de côté l\'actuelle. Les joueurs reçoivent la version restaurée au prochain lancement.',
                [
                    'prefix' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Préfixe du mod (ex. geomods).'],
                    'instance' => ['type' => 'string', 'maxLength' => 64],
                    'subfolder' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Défaut « mods ».'],
                    'notify' => ['type' => 'string', 'maxLength' => 300, 'description' => 'Annonce launcher (optionnelle).'],
                ], ['prefix'],
                [
                    'prefix' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._+]+$/'],
                    'instance' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
                    'subfolder' => 'sometimes|nullable|string|max:64',
                    'notify' => 'sometimes|nullable|string|max:300',
                ],
                function (array $a, McpContext $ctx) {
                    try {
                        $r = \App\Services\ModpackPublisher::rollback($a['instance'] ?? null, $a['subfolder'] ?? 'mods', $a['prefix']);
                    } catch (\RuntimeException $e) {
                        throw new McpToolError($e->getMessage());
                    }
                    if (! empty($a['notify'])) {
                        OptionsNotification::create(['type' => 'info', 'message' => $a['notify'], 'active' => true, 'expires_at' => now()->addDays(3)]);
                    }
                    $ctx->audit('modpack.rollback', null, [], ['instance' => $a['instance'] ?? null] + $r);

                    return $r;
                }),

            McpTool::make('modpack_remove_file', 'admin',
                'Retire un jar du modpack du launcher (mis de côté hors modpack, récupérable sur le serveur). Les joueurs le perdent au prochain lancement.',
                [
                    'instance' => ['type' => 'string', 'maxLength' => 64],
                    'path' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Chemin relatif, ex. mods/geomods-3.21.0.jar.'],
                ], ['path'],
                ['instance' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'], 'path' => 'required|string|max:200'],
                function (array $a, McpContext $ctx) {
                    try {
                        $r = \App\Services\ModpackPublisher::remove($a['instance'] ?? null, $a['path']);
                    } catch (\RuntimeException $e) {
                        throw new McpToolError($e->getMessage());
                    }
                    $ctx->audit('modpack.remove', null, [], ['instance' => $a['instance'] ?? null] + $r);

                    return $r;
                }, true),

            McpTool::make('ignored_folder_set', 'admin',
                'Ajoute (add=true) ou retire (add=false) un dossier de la liste « ignored » envoyée au launcher : la vérification '
                . 'du modpack ne supprime jamais ces chemins du dossier de jeu (ex. « instances », « saves »). Chemin relatif, sans « .. ».',
                ['folder' => ['type' => 'string', 'maxLength' => 100], 'add' => ['type' => 'boolean']], ['folder', 'add'],
                ['folder' => ['required', 'string', 'min:1', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+(\/[A-Za-z0-9_.\-]+)*$/', 'not_regex:/(^|\/)\.\.(\/|$)/'], 'add' => 'required|boolean'],
                function (array $a, McpContext $ctx) {
                    $folder = trim($a['folder']);
                    $existing = \App\Models\OptionsIgnore::where('folder_name', $folder)->first();
                    if ($a['add']) {
                        if (!$existing) {
                            $row = \App\Models\OptionsIgnore::create(['folder_name' => $folder]);
                            $ctx->audit('ignore.folder.add', $row, [], ['folder' => $folder]);
                        }
                    } elseif ($existing) {
                        $ctx->audit('ignore.folder.delete', $existing, ['folder' => $folder]);
                        \App\Models\OptionsIgnore::where('folder_name', $folder)->delete();
                    }

                    return ['ignored' => \App\Models\OptionsIgnore::pluck('folder_name')->values()->all()];
                }),

            McpTool::make('notification_delete', 'admin',
                'Supprime définitivement UNE annonce du launcher (irréversible).',
                ['id' => ['type' => 'integer', 'minimum' => 1]], ['id'], ['id' => 'required|integer|min:1'],
                function (array $a, McpContext $ctx) {
                    $n = OptionsNotification::find($a['id']) ?? throw new McpToolError('Annonce introuvable.');
                    $ctx->audit('notification.delete', $n, ['type' => $n->type, 'message' => $n->message, 'active' => (bool) $n->active]);
                    $n->delete();

                    return ['deleted' => true, 'id' => $a['id']];
                }, true),

            McpTool::make('notification_purge', 'admin',
                'Supprime en masse des annonces du launcher : « expired » (expirées), « inactive » (désactivées) ou « all » (toutes). Irréversible.',
                ['scope' => ['type' => 'string', 'enum' => ['expired', 'inactive', 'all']]], ['scope'],
                ['scope' => 'required|in:expired,inactive,all'],
                function (array $a, McpContext $ctx) {
                    $q = OptionsNotification::query();
                    match ($a['scope']) {
                        'expired'  => $q->whereNotNull('expires_at')->where('expires_at', '<=', now()),
                        'inactive' => $q->where('active', false),
                        default    => null,
                    };
                    $n = $q->count();
                    $q->delete();
                    $ctx->audit('notification.purge', null, [], ['scope' => $a['scope'], 'deleted' => $n]);

                    return ['scope' => $a['scope'], 'deleted' => $n];
                }, true),
        ];
    }

    private static function optionSet(array $a, McpContext $ctx): array
    {
        $rules = self::optionRules()[$a['section']];
        $key = $a['key'];
        if (! array_key_exists($key, $rules)) {
            throw new McpToolError("Réglage « {$key} » non modifiable par MCP (inconnu ou sensible). Clés de la section {$a['section']} : " . implode(', ', array_keys($rules)) . '.');
        }
        if (! array_key_exists('value', $a)) {
            throw new McpToolError('Le champ « value » est obligatoire (null pour vider un champ optionnel).');
        }
        $v = Validator::make(['value' => $a['value']], ['value' => $rules[$key]]);
        if ($v->fails()) {
            throw new McpToolError("Valeur invalide pour {$key} : " . $v->errors()->first('value'));
        }
        $value = $a['value'];
        if (is_string($rules[$key]) && str_contains($rules[$key], 'boolean')) {
            $value = (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
        } elseif (is_string($rules[$key]) && str_contains($rules[$key], 'integer')) {
            $value = (int) $value;
        }

        $model = (self::MODELS[$a['section']])::first();
        if (! $model) {
            throw new McpToolError("Section « {$a['section']} » non initialisée : ouvrez-la une fois dans le panel.");
        }
        if ($a['section'] === 'general' && in_array($key, ['min_ram', 'max_ram'], true)) {
            $min = $key === 'min_ram' ? $value : (int) $model->min_ram;
            $max = $key === 'max_ram' ? $value : (int) $model->max_ram;
            if ($min > $max) {
                throw new McpToolError('min_ram ne peut pas dépasser max_ram.');
            }
        }

        $before = $model->getAttribute($key);
        $model->forceFill([$key => $value])->save();
        $ctx->audit('option.set', $model, [$a['section'] . '.' . $key => $before], [$a['section'] . '.' . $key => $model->getAttribute($key)], self::DISCORD[$a['section']] ?? null);

        return ['section' => $a['section'], 'key' => $key, 'before' => $before, 'after' => $model->getAttribute($key)];
    }

    private static function serverUpsert(array $a, McpContext $ctx): array
    {
        $fields = array_diff_key($a, ['server_id' => 1]);
        if (isset($fields['instance_slug']) && $fields['instance_slug'] !== null) {
            $clash = OptionsServer::where('instance_slug', $fields['instance_slug'])
                ->when(isset($a['server_id']), fn ($q) => $q->where('server_id', '!=', $a['server_id']))->exists();
            if ($clash) {
                throw new McpToolError('Ce slug d\'instance est déjà utilisé.');
            }
        }
        if (isset($fields['server_port'])) {
            $fields['server_port'] = (string) $fields['server_port'];
        }
        if (isset($fields['test_port']) && $fields['test_port'] !== null) {
            $fields['test_port'] = (string) $fields['test_port'];
        }
        if (($fields['loader_type'] ?? null) === 'vanilla') {
            $fields['loader_activation'] = false;
            $fields['loader_type'] = 'forge';
            $fields['loader_build_version'] = null;
        }

        if (isset($a['server_id'])) {
            $s = OptionsServer::where('server_id', $a['server_id'])->first() ?? throw new McpToolError('Serveur introuvable.');
            if ($fields === []) {
                throw new McpToolError('Aucun champ à modifier.');
            }
            $before = array_intersect_key($s->only(array_keys($fields)), $fields);
            $s->update($fields);
            $ctx->audit('server.edit', $s, $before, $fields, 'server.edit');
            $created = false;
        } else {
            foreach (['server_name', 'server_ip', 'server_port'] as $req) {
                if (! isset($fields[$req])) {
                    throw new McpToolError("Création d'un serveur : « {$req} » est obligatoire.");
                }
            }
            $next = max(1000, (int) (OptionsServer::max('server_id') ?? 0) + 1);
            $s = OptionsServer::create($fields + ['server_id' => $next, 'type' => 'minecraft', 'is_default' => ! OptionsServer::exists()]);
            $ctx->audit('server.add', $s, [], $fields, 'server.add');
            $created = true;
        }

        return ['created' => $created, 'server_id' => $s->server_id, 'name' => $s->server_name, 'instance_slug' => $s->instance_slug];
    }
}

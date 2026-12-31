<?php

namespace App\Http\Controllers;

use App\Models\OptionsServer;
use App\Models\OptionsGeneral;
use App\Models\OptionsIgnore;
use App\Models\OptionsLoader;
use App\Models\AuditLog;
use App\Request\AzuriomApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class AdminServerController extends Controller
{
    private $azuriomApi;

    public function __construct()
    {
        try {
            $this->azuriomApi = new AzuriomApi();
        } catch (\RuntimeException $e) {
        }
    }

    public function show()
    {
        $options = OptionsGeneral::first();
        $error = null;

        $servers = OptionsServer::orderByDesc('is_default')->orderBy('server_id')->get();

        $defaultServers = [];
        foreach ($servers as $server) {
            $defaultServers[$server->server_id] = $server->is_default;
        }

        $serversArray = $servers->map(function($server) {
            $slug = $server->instance_slug ?: (string) $server->server_id;
            $stableFolder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($server->data_folder ?: $slug));
            $stablePath = storage_path('app/public/data/' . $stableFolder);
            $stableExists = $stableFolder !== '' && is_dir($stablePath);
            $stableMods = $stableExists ? count(glob($stablePath . '/mods/*.jar') ?: []) : 0;
            // Fallback racine pour l'instance par défaut si son sous-dossier est vide
            $usesRootFallback = $server->is_default && $stableMods === 0 && is_dir(storage_path('app/public/data/mods'));
            if ($usesRootFallback) {
                $stableMods = count(glob(storage_path('app/public/data/mods/*.jar')) ?: []);
            }

            $testFolder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($server->test_data_folder ?: ($slug . '-test')));
            $testPath = storage_path('app/public/data/' . $testFolder);
            $testExists = $testFolder !== '' && is_dir($testPath);
            $testMods = $testExists ? count(glob($testPath . '/mods/*.jar') ?: []) : 0;

            return [
                'id' => $server->server_id,
                'instance_slug' => $server->instance_slug,
                'name' => $server->server_name,
                'address' => $server->server_ip,
                'port' => $server->server_port,
                'type' => $server->type ?? 'minecraft',
                'icon' => $server->icon,
                'icon_local' => $server->icon_local,
                'icon_url' => $server->icon_url,
                'minecraft_version' => $server->minecraft_version,
                'loader_type' => $server->loader_type,
                'loader_build_version' => $server->loader_build_version,
                'loader_activation' => $server->loader_activation,
                'data_folder' => $server->data_folder,
                'theme_color' => $server->theme_color,
                'site_url' => $server->site_url,
                'azauth_url' => $server->azauth_url,
                'news_url' => $server->news_url,
                'map_url' => $server->map_url,
                'discord_url' => $server->discord_url,
                'description' => $server->description,
                'allow_fallback_account' => (bool) ($server->allow_fallback_account ?? true),
                'geoventure_features' => $server->hasGeoventureFeatures(),
                'channel' => $server->channel ?: 'stable',
                'allowed_roles' => $server->allowed_roles,
                'test_roles' => $server->test_roles ?: implode(', ', OptionsServer::DEFAULT_TEST_ROLES),
                'test_ip' => $server->test_ip,
                'test_port' => $server->test_port,
                'test_data_folder' => $server->test_data_folder,
                'test_minecraft_version' => $server->test_minecraft_version,
                'test_loader_type' => $server->test_loader_type,
                'test_loader_build_version' => $server->test_loader_build_version,
                'stable_folder_resolved' => $stableFolder,
                'stable_folder_exists' => $stableExists || $usesRootFallback,
                'stable_uses_root' => $usesRootFallback,
                'stable_mods_count' => $stableMods,
                'test_folder_resolved' => $testFolder,
                'test_folder_exists' => $testExists,
                'test_mods_count' => $testMods,
            ];
        })->toArray();

        return view('admin.server', [
            'servers' => $serversArray,
            'options' => $options,
            'error' => $error,
            'defaultServers' => $defaultServers
        ]);
    }

    public function sync()
    {
        $options = OptionsGeneral::first();

        if (!$options || !$options->azuriom_url) {
            return redirect()->route('admin.server')->with('error', __('messages.server.config_error'));
        }

        try {
            if (!$this->azuriomApi) {
                $this->azuriomApi = new AzuriomApi();
            }

            $serversResponse = $this->azuriomApi->getServers();
            if (!$serversResponse->successful()) {
                throw new \RuntimeException('Impossible de contacter l\'API Azuriom');
            }

            $servers = $serversResponse->json();
            $syncedCount = 0;
            $isFirstServer = true;
            $hasDefaultServer = OptionsServer::where('is_default', true)->exists();

            foreach ($servers as $server) {
                $iconPath = $server['icon'] ?? null;
                if ($iconPath) {
                    $iconPath = ltrim($iconPath, '/');
                    if (str_starts_with($iconPath, 'storage/')) {
                        $iconPath = substr($iconPath, 8);
                    }
                }

                $serverModel = OptionsServer::updateOrCreate(
                    ['server_id' => $server['id']],
                    [
                        'server_name' => $server['name'],
                        'server_ip' => $server['address'],
                        'server_port' => (string)$server['port'],
                        'icon' => $iconPath,
                        'type' => $server['type']
                    ]
                );

                if (!$hasDefaultServer && $isFirstServer) {
                    $serverModel->is_default = true;
                    $serverModel->save();
                    $hasDefaultServer = true;
                }

                $syncedCount++;
                $isFirstServer = false;
            }

            return redirect()->route('admin.server')->with('success', __('messages.flash.server_sync_success', ['count' => $syncedCount]));

        } catch (\RuntimeException $e) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_sync_error') . ' ' . $e->getMessage());
        }
    }

    public function setDefaultServer(Request $request)
    {
        $request->validate([
            'server_id' => 'required|integer'
        ]);

        // Mettre à jour tous les serveurs pour désélectionner le serveur par défaut
        OptionsServer::where('is_default', true)->update(['is_default' => false]);
        $server = OptionsServer::where('server_id', $request->server_id)->first();
        if ($server) {
            $server->is_default = true;
            $server->save();

            return redirect()->route('admin.server')->with('success', __('messages.flash.server_set_default', ['name' => $server->server_name]));
        }

        \Log::error('Serveur non trouvé', ['server_id' => $request->server_id]);
        return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
    }

    public function addServer(Request $request)
    {
        $validated = $request->validate([
            'server_name'          => 'required|string|max:255',
            'server_ip'            => 'required|string|max:255',
            'server_port'          => 'required|integer|min:1|max:65535',
            'type'                 => 'nullable|string|max:255',
            'icon'                 => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'instance_slug'        => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/|unique:options_server,instance_slug',
            'minecraft_version'    => 'nullable|string|max:32',
            'loader_type'          => 'nullable|string|in:forge,neoForge,fabric,vanilla',
            'loader_build_version' => 'nullable|string|max:64',
            'loader_activation'    => 'nullable|boolean',
            'data_folder'          => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/',
            'theme_color'          => 'nullable|string|regex:/^#[0-9a-fA-F]{6}$/',
            'site_url'             => 'nullable|url|max:255|starts_with:https://,http://',
            'azauth_url'           => 'nullable|url|max:255|starts_with:https://,http://',
            'news_url'             => 'nullable|url|max:255|starts_with:https://,http://',
            'map_url'              => 'nullable|url|max:255|starts_with:https://,http://',
            'discord_url'          => 'nullable|url|max:255|starts_with:https://,http://',
            'description'          => 'nullable|string|max:255',
            'allow_fallback_account' => 'nullable|boolean',
            'geoventure_features'  => 'nullable|boolean',
            'channel'              => 'nullable|string|in:stable,test,both',
            'allowed_roles'        => 'nullable|string|max:1000',
            'test_roles'           => 'nullable|string|max:1000',
            'test_ip'              => 'nullable|string|max:255',
            'test_port'            => 'nullable|integer|min:1|max:65535',
            'test_data_folder'     => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/',
            'test_minecraft_version'    => 'nullable|string|max:32|required_with:test_loader_type,test_loader_build_version',
            'test_loader_type'          => 'nullable|string|in:forge,neoForge,fabric|required_with:test_minecraft_version,test_loader_build_version',
            'test_loader_build_version' => 'nullable|string|max:64|required_with:test_minecraft_version,test_loader_type',
            'init_folder'          => 'nullable|boolean',
        ]);

        $nextId = (int) (OptionsServer::max('server_id') ?? 0) + 1;
        if ($nextId < 1000) {
            $nextId = 1000;
        }

        $iconPath = null;
        if ($request->hasFile('icon')) {
            $iconPath = $request->file('icon')->store('server_icons', 'public');
        }

        $isFirst = !OptionsServer::exists();
        $isVanilla = ($validated['loader_type'] ?? null) === 'vanilla';
        $loaderActivation = $isVanilla
            ? false
            : ($request->has('loader_activation') ? (bool) $request->input('loader_activation') : true);
        $loaderType = $isVanilla ? 'forge' : ($validated['loader_type'] ?? 'forge');

        $server = OptionsServer::create([
            'server_id'            => $nextId,
            'instance_slug'        => $validated['instance_slug'] ?? null,
            'server_name'          => $validated['server_name'],
            'server_ip'            => $validated['server_ip'],
            'server_port'          => (string) $validated['server_port'],
            'type'                 => $validated['type'] ?? 'minecraft',
            'icon_local'           => $iconPath,
            'minecraft_version'    => $validated['minecraft_version'] ?? null,
            'loader_type'          => $loaderType,
            'loader_build_version' => $isVanilla ? null : ($validated['loader_build_version'] ?? null),
            'loader_activation'    => $loaderActivation,
            'data_folder'          => $validated['data_folder'] ?? null,
            'theme_color'          => $validated['theme_color'] ?? null,
            'site_url'             => $validated['site_url'] ?? null,
            'azauth_url'           => $validated['azauth_url'] ?? null,
            'news_url'             => $validated['news_url'] ?? null,
            'map_url'              => $validated['map_url'] ?? null,
            'discord_url'          => $validated['discord_url'] ?? null,
            'description'          => $validated['description'] ?? null,
            'allow_fallback_account' => $request->has('allow_fallback_account') ? $request->boolean('allow_fallback_account') : true,
            'geoventure_features'  => $request->has('geoventure_features') ? $request->boolean('geoventure_features') : $isFirst,
            'channel'              => $validated['channel'] ?? 'stable',
            'allowed_roles'        => $validated['allowed_roles'] ?? null,
            'test_roles'           => $validated['test_roles'] ?? null,
            'test_ip'              => $validated['test_ip'] ?? null,
            'test_port'            => isset($validated['test_port']) ? (string) $validated['test_port'] : null,
            'test_data_folder'     => $validated['test_data_folder'] ?? null,
            'test_minecraft_version'    => $validated['test_minecraft_version'] ?? null,
            'test_loader_type'          => $validated['test_loader_type'] ?? null,
            'test_loader_build_version' => $validated['test_loader_build_version'] ?? null,
            'is_default'           => $isFirst,
        ]);

        if ($request->boolean('init_folder')) {
            $folder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($server->data_folder ?: $server->instance_slug));
            if ($folder !== '') {
                File::ensureDirectoryExists(storage_path('app/public/data/' . $folder . '/mods'));
                OptionsIgnore::firstOrCreate(['folder_name' => $folder]);
            }
        }

        AuditLog::record('server.add', $server, [
            'name' => $server->server_name,
            'ip'   => $server->server_ip,
            'port' => $server->server_port,
        ]);

        return redirect()->route('admin.server')->with('success', __('messages.flash.server_added', ['name' => $server->server_name]));
    }

    public function editServer(Request $request, $serverId)
    {
        $validated = $request->validate([
            'server_name'          => 'required|string|max:255',
            'server_ip'            => 'required|string|max:255',
            'server_port'          => 'required|integer|min:1|max:65535',
            'type'                 => 'nullable|string|max:255',
            'instance_slug'        => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/', Rule::unique('options_server', 'instance_slug')->ignore($serverId, 'server_id')],
            'minecraft_version'    => 'nullable|string|max:32',
            'loader_type'          => 'nullable|string|in:forge,neoForge,fabric,vanilla',
            'loader_build_version' => 'nullable|string|max:64',
            'loader_activation'    => 'nullable|boolean',
            'data_folder'          => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/',
            'theme_color'          => 'nullable|string|regex:/^#[0-9a-fA-F]{6}$/',
            'site_url'             => 'nullable|url|max:255|starts_with:https://,http://',
            'azauth_url'           => 'nullable|url|max:255|starts_with:https://,http://',
            'news_url'             => 'nullable|url|max:255|starts_with:https://,http://',
            'map_url'              => 'nullable|url|max:255|starts_with:https://,http://',
            'discord_url'          => 'nullable|url|max:255|starts_with:https://,http://',
            'description'          => 'nullable|string|max:255',
            'allow_fallback_account' => 'nullable|boolean',
            'geoventure_features'  => 'nullable|boolean',
            'channel'              => 'nullable|string|in:stable,test,both',
            'allowed_roles'        => 'nullable|string|max:1000',
            'test_roles'           => 'nullable|string|max:1000',
            'test_ip'              => 'nullable|string|max:255',
            'test_port'            => 'nullable|integer|min:1|max:65535',
            'test_data_folder'     => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/',
            'test_minecraft_version'    => 'nullable|string|max:32|required_with:test_loader_type,test_loader_build_version',
            'test_loader_type'          => 'nullable|string|in:forge,neoForge,fabric|required_with:test_minecraft_version,test_loader_build_version',
            'test_loader_build_version' => 'nullable|string|max:64|required_with:test_minecraft_version,test_loader_type',
        ]);

        $server = OptionsServer::where('server_id', $serverId)->first();
        if (!$server) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
        }

        $isVanilla = ($validated['loader_type'] ?? null) === 'vanilla';
        $loaderActivation = $isVanilla
            ? false
            : ($request->has('loader_activation') ? (bool) $request->input('loader_activation') : (bool) $server->loader_activation);
        $loaderType = $isVanilla ? 'forge' : ($validated['loader_type'] ?? $server->loader_type ?? 'forge');

        $server->update([
            'server_name'          => $validated['server_name'],
            'server_ip'            => $validated['server_ip'],
            'server_port'          => (string) $validated['server_port'],
            'type'                 => $validated['type'] ?? $server->type ?? 'minecraft',
            'instance_slug'        => $validated['instance_slug'] ?? null,
            'minecraft_version'    => $validated['minecraft_version'] ?? null,
            'loader_type'          => $loaderType,
            'loader_build_version' => $isVanilla ? null : ($validated['loader_build_version'] ?? null),
            'loader_activation'    => $loaderActivation,
            'data_folder'          => $validated['data_folder'] ?? null,
            'theme_color'          => $validated['theme_color'] ?? null,
            'site_url'             => $validated['site_url'] ?? null,
            'azauth_url'           => $validated['azauth_url'] ?? null,
            'news_url'             => $validated['news_url'] ?? null,
            'map_url'              => $validated['map_url'] ?? null,
            'discord_url'          => $validated['discord_url'] ?? null,
            'description'          => $validated['description'] ?? null,
            'allow_fallback_account' => $request->has('allow_fallback_account') ? $request->boolean('allow_fallback_account') : (bool) ($server->allow_fallback_account ?? true),
            'geoventure_features'  => $request->has('geoventure_features') ? $request->boolean('geoventure_features') : $server->geoventure_features,
            'channel'              => $validated['channel'] ?? 'stable',
            'allowed_roles'        => $validated['allowed_roles'] ?? null,
            'test_roles'           => $validated['test_roles'] ?? null,
            'test_ip'              => $validated['test_ip'] ?? null,
            'test_port'            => isset($validated['test_port']) ? (string) $validated['test_port'] : null,
            'test_data_folder'     => $validated['test_data_folder'] ?? null,
            'test_minecraft_version'    => $validated['test_minecraft_version'] ?? null,
            'test_loader_type'          => $validated['test_loader_type'] ?? null,
            'test_loader_build_version' => $validated['test_loader_build_version'] ?? null,
        ]);

        // Garde la config loader globale cohérente si on modifie l'instance par défaut.
        if ($server->is_default && !empty($server->minecraft_version)) {
            $globalLoader = OptionsLoader::first() ?: new OptionsLoader();
            $globalLoader->fill([
                'minecraft_version'    => $server->minecraft_version,
                'loader_activation'    => (bool) $server->loader_activation,
                'loader_type'          => $server->loader_type ?: 'forge',
                'loader_forge_version' => $server->loader_build_version,
                'loader_build_version' => $server->loader_build_version,
            ]);
            $globalLoader->save();
        }

        AuditLog::record('server.edit', $server, [
            'name' => $server->server_name,
            'ip'   => $server->server_ip,
            'port' => $server->server_port,
        ]);

        return redirect()->route('admin.server')->with('success', __('messages.flash.server_edited', ['name' => $server->server_name]));
    }

    /**
     * Initialise le dossier modpack (data/<folder>/mods) d'une instance et l'ajoute aux dossiers ignorés
     * du modpack racine afin d'éviter toute fuite de mods vers l'instance principale.
     */
    public function initFolder(Request $request, $serverId)
    {
        $server = OptionsServer::where('server_id', $serverId)->first();
        if (!$server) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
        }

        $channel = $request->input('channel') === 'test' ? 'test' : 'stable';
        $slug = $server->instance_slug ?: (string) $server->server_id;
        $rawFolder = $channel === 'test'
            ? ($server->test_data_folder ?: ($slug . '-test'))
            : ($server->data_folder ?: $slug);
        $folder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $rawFolder);

        if ($folder === '' || in_array($folder, ['mods', 'config', 'resourcepacks', 'shaderpacks'], true)) {
            return redirect()->route('admin.server')->with('error', 'Nom de dossier modpack invalide pour cette instance.');
        }

        File::ensureDirectoryExists(storage_path('app/public/data/' . $folder . '/mods'));
        OptionsIgnore::firstOrCreate(['folder_name' => $folder]);

        AuditLog::record('server.init_folder', $server, [
            'channel' => $channel,
            'folder'  => $folder,
        ]);

        return redirect()
            ->route('admin.server')
            ->with('success', "Dossier modpack « data/{$folder}/mods » initialisé et ajouté aux dossiers ignorés de la racine.");
    }

    public function deleteServer($serverId)
    {
        $server = OptionsServer::where('server_id', $serverId)->first();
        if (!$server) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
        }

        $wasDefault = (bool) $server->is_default;
        $name = $server->server_name;

        if ($server->icon_local) {
            \Storage::disk('public')->delete($server->icon_local);
        }

        AuditLog::record('server.delete', $server, ['name' => $name]);
        $server->delete();

        if ($wasDefault) {
            $fallback = OptionsServer::first();
            if ($fallback) {
                $fallback->is_default = true;
                $fallback->save();
            }
        }

        return redirect()->route('admin.server')->with('success', __('messages.flash.server_deleted', ['name' => $name]));
    }

    public function updateIcon(Request $request, $serverId)
    {
        $request->validate([
            'icon' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $server = OptionsServer::where('server_id', $serverId)->first();

        if (!$server) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
        }

        if ($server->icon_local) {
            \Storage::disk('public')->delete($server->icon_local);
        }

        $path = $request->file('icon')->store('server_icons', 'public');
        $server->icon_local = $path;
        $server->save();

        AuditLog::record('server.icon.update', $server, ['name' => $server->server_name, 'path' => $path]);

        return redirect()->route('admin.server')->with('success', __('messages.flash.server_icon_updated', ['name' => $server->server_name]));
    }

    public function deleteIcon($serverId)
    {
        $server = OptionsServer::where('server_id', $serverId)->first();

        if (!$server) {
            return redirect()->route('admin.server')->with('error', __('messages.flash.server_not_found'));
        }

        if ($server->icon_local) {
            \Storage::disk('public')->delete($server->icon_local);
            $server->icon_local = null;
            $server->save();

            AuditLog::record('server.icon.delete', $server, ['name' => $server->server_name]);
        }

        return redirect()->route('admin.server')->with('success', __('messages.flash.server_icon_deleted', ['name' => $server->server_name]));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OptionsLoader;
use App\Models\OptionsServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AdminLoaderController extends Controller
{
    public const SUPPORTED_LOADERS = ['forge', 'neoForge', 'fabric'];

    public function index(Request $request)
    {
        $globalRow = OptionsLoader::first();
        $servers = OptionsServer::orderByDesc('is_default')->orderBy('server_id')->get();
        $requested = (string) $request->query('instance', '');

        $selectedServer = null;
        if ($requested === 'global') {
            $selectedKey = 'global';
        } elseif ($requested !== '') {
            $selectedServer = OptionsServer::resolveInstance($requested);
            $selectedKey = $selectedServer
                ? ($selectedServer->instance_slug ?: (string) $selectedServer->server_id)
                : ($servers->first() ? ($servers->first()->instance_slug ?: (string) $servers->first()->server_id) : 'global');
            if (!$selectedServer) {
                $selectedServer = $servers->first();
            }
        } else {
            $selectedServer = $servers->first();
            $selectedKey = $selectedServer
                ? ($selectedServer->instance_slug ?: (string) $selectedServer->server_id)
                : 'global';
        }

        // Valeurs effectives affichées dans le formulaire
        $row = (object) [
            'minecraft_version'    => $selectedServer
                ? ($selectedServer->minecraft_version ?: ($globalRow->minecraft_version ?? '1.20.1'))
                : ($globalRow->minecraft_version ?? '1.20.1'),
            'loader_activation'    => $selectedServer
                ? ($selectedServer->loader_activation !== null ? (bool) $selectedServer->loader_activation : ($globalRow ? (bool) $globalRow->loader_activation : true))
                : ($globalRow ? (bool) $globalRow->loader_activation : true),
            'loader_type'          => $selectedServer
                ? ($selectedServer->loader_type ?: ($globalRow->loader_type ?? 'forge'))
                : ($globalRow->loader_type ?? 'forge'),
            'loader_build_version' => $selectedServer
                ? ($selectedServer->loader_build_version ?? '')
                : ($globalRow->loader_build_version ?? ''),
            'loader_forge_version' => $selectedServer
                ? ($selectedServer->loader_build_version ?? '')
                : ($globalRow->loader_forge_version ?? $globalRow->loader_build_version ?? ''),
        ];

        return view('admin.loader', compact('row', 'servers', 'selectedServer', 'selectedKey', 'globalRow'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'target'               => 'nullable|string|max:64',
            'minecraft_version'    => 'required|string|max:32',
            'loader_activation'    => 'required|boolean',
            'loader_type'          => 'required|string|in:forge,neoForge,fabric,vanilla',
            'loader_forge_version' => 'nullable|string|max:64',
            'loader_build_version' => 'nullable|string|max:64',
        ]);

        $isVanilla = $validated['loader_type'] === 'vanilla' || !$validated['loader_activation'];
        $loaderType = $isVanilla ? 'forge' : $validated['loader_type'];
        $loaderActivation = !$isVanilla;
        $buildVersion = $isVanilla
            ? null
            : trim((string) ($validated['loader_build_version'] ?: $validated['loader_forge_version'] ?: ''));

        $target = (string) ($validated['target'] ?? 'global');

        if ($target !== '' && $target !== 'global') {
            $server = OptionsServer::resolveInstance($target);
            if (!$server) {
                return redirect()->route('admin.loader')->with('error', __('messages.flash.server_not_found'));
            }
            $server->update([
                'minecraft_version'    => trim($validated['minecraft_version']),
                'loader_activation'    => $loaderActivation,
                'loader_type'          => $loaderType,
                'loader_build_version' => $buildVersion ?: null,
            ]);

            // Si c'est l'instance par défaut, on garde le fallback global cohérent.
            if ($server->is_default) {
                $global = OptionsLoader::first() ?: new OptionsLoader();
                $global->fill([
                    'minecraft_version'    => trim($validated['minecraft_version']),
                    'loader_activation'    => $loaderActivation,
                    'loader_type'          => $loaderType,
                    'loader_forge_version' => $buildVersion,
                    'loader_build_version' => $buildVersion,
                ]);
                $global->save();
            }

            AuditLog::record('loader.update', $server, [
                'instance'   => $server->instance_slug ?: $server->server_id,
                'mc_version' => $server->minecraft_version,
                'loader'     => $loaderActivation ? ($loaderType . ' ' . $buildVersion) : 'vanilla',
            ]);

            $slug = $server->instance_slug ?: (string) $server->server_id;
            return redirect()
                ->route('admin.loader', ['instance' => $slug])
                ->with('success', __('messages.flash.loader_updated') . ' (' . $server->server_name . ')');
        }

        $optionsLoader = OptionsLoader::first() ?: new OptionsLoader();
        $optionsLoader->fill([
            'minecraft_version'    => trim($validated['minecraft_version']),
            'loader_activation'    => $loaderActivation,
            'loader_type'          => $loaderType,
            'loader_forge_version' => $buildVersion,
            'loader_build_version' => $buildVersion,
        ]);
        $optionsLoader->save();

        AuditLog::record('loader.update', $optionsLoader, [
            'instance'   => 'global',
            'mc_version' => $optionsLoader->minecraft_version,
            'loader'     => $loaderActivation ? ($loaderType . ' ' . $buildVersion) : 'vanilla',
        ]);

        return redirect()
            ->route('admin.loader', ['instance' => 'global'])
            ->with('success', __('messages.flash.loader_updated'));
    }

    public function getForgeBuilds(Request $request)
    {
        $validated = $request->validate([
            'mc_version' => ['required', 'string', 'regex:/^\d+\.\d+(\.\d+)?$/'],
        ]);

        $mcVersion = $validated['mc_version'];
        $builds = Cache::remember("loader.forge.{$mcVersion}", 600, function () use ($mcVersion) {
            $url = "https://files.minecraftforge.net/net/minecraftforge/forge/index_{$mcVersion}.html";
            $response = Http::timeout(10)->get($url);
            $out = [];
            if ($response->successful()) {
                $dom = new \DOMDocument();
                libxml_use_internal_errors(true);
                $dom->loadHTML($response->body());
                libxml_clear_errors();

                $xpath = new \DOMXPath($dom);
                $links = $xpath->query('//a[contains(@href, "maven.minecraftforge.net/net/minecraftforge/forge/")]');
                foreach ($links as $link) {
                    $href = $link->getAttribute('href');
                    if (preg_match('/forge\/([\d\.\-]+)\/forge-\1-/', $href, $matches)) {
                        $version = $matches[1];
                        if (!in_array($version, $out, true)) {
                            $out[] = $version;
                        }
                    }
                }
            }
            return $out;
        });

        return response()->json(['builds' => $builds]);
    }

    public function getNeoForgeBuilds(Request $request)
    {
        $validated = $request->validate([
            'mc_version' => ['nullable', 'string', 'regex:/^\d+\.\d+(\.\d+)?$/'],
        ]);

        $mcVersion = $validated['mc_version'] ?? '';
        $allVersions = Cache::remember('loader.neoforge.all', 600, function () {
            $url = 'https://maven.neoforged.net/api/maven/versions/releases/net/neoforged/neoforge';
            $response = Http::timeout(12)->get($url);
            if (!$response->successful()) {
                return [];
            }
            $list = $response->json('versions', []);
            return is_array($list) ? array_reverse($list) : [];
        });

        // Filtre par version MC : 1.21.1 -> préfixe "21.1.", 1.20.4 -> "20.4.", 1.21 -> "21.0."
        $prefix = '';
        if (preg_match('/^1\.(\d+)(?:\.(\d+))?$/', $mcVersion, $m)) {
            $minor = $m[1];
            $patch = $m[2] ?? '0';
            $prefix = "{$minor}.{$patch}.";
        }

        $builds = $prefix !== ''
            ? array_values(array_filter($allVersions, fn ($v) => is_string($v) && str_starts_with($v, $prefix)))
            : array_slice($allVersions, 0, 80);

        return response()->json(['builds' => array_slice($builds, 0, 80)]);
    }

    public function getFabricVersions()
    {
        $versions = Cache::remember('loader.fabric.versions', 600, function () {
            $response = Http::timeout(10)->get('https://meta.fabricmc.net/v2/versions/loader');
            if (!$response->successful()) {
                return [];
            }
            $data = $response->json();
            if (!is_array($data)) {
                return [];
            }
            // Stables en priorité
            usort($data, fn ($a, $b) => ((int) ($b['stable'] ?? false)) <=> ((int) ($a['stable'] ?? false)));
            return array_slice($data, 0, 60);
        });

        return response()->json(['versions' => $versions]);
    }
}

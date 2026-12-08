<?php

namespace App\Http\Controllers;

use App\Models\OptionsMods;
use App\Models\OptionsServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminModController extends Controller
{
    public function index(Request $request)
    {
        $servers = OptionsServer::orderByDesc('is_default')->orderBy('server_id')->get();

        // Liste des dossiers modpack consultables (chaque instance Stable/Test + racine)
        $targets = [];
        foreach ($servers as $s) {
            $slug = $s->instance_slug ?: (string) $s->server_id;
            $stableFolder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($s->data_folder ?: $slug));
            $stableDir = $stableFolder !== '' ? storage_path('app/public/data/' . $stableFolder . '/mods') : storage_path('app/public/data/mods');
            $targets[$slug] = [
                'key'      => $slug,
                'label'    => $s->server_name . ' (Stable)',
                'slug'     => $slug,
                'folder'   => $stableFolder !== '' ? "data/{$stableFolder}/mods" : 'data/mods',
                'dir'      => $stableDir,
                'exists'   => is_dir($stableDir),
                'count'    => is_dir($stableDir) ? count(glob($stableDir . '/*.jar') ?: []) : 0,
                'color'    => $s->theme_color ?: '#64748b',
            ];

            if (in_array($s->channel, ['both', 'test'], true)) {
                $testFolder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($s->test_data_folder ?: ($slug . '-test')));
                if ($testFolder !== '' && $testFolder !== $stableFolder) {
                    $testDir = storage_path('app/public/data/' . $testFolder . '/mods');
                    $targets[$testFolder] = [
                        'key'    => $testFolder,
                        'label'  => $s->server_name . ' (Test)',
                        'slug'   => $slug,
                        'folder' => "data/{$testFolder}/mods",
                        'dir'    => $testDir,
                        'exists' => is_dir($testDir),
                        'count'  => is_dir($testDir) ? count(glob($testDir . '/*.jar') ?: []) : 0,
                        'color'  => '#f59e0b',
                    ];
                }
            }
        }

        $rootDir = storage_path('app/public/data/mods');
        $targets['root'] = [
            'key'    => 'root',
            'label'  => 'Modpack racine (data/mods)',
            'slug'   => '',
            'folder' => 'data/mods',
            'dir'    => $rootDir,
            'exists' => is_dir($rootDir),
            'count'  => is_dir($rootDir) ? count(glob($rootDir . '/*.jar') ?: []) : 0,
            'color'  => '#64748b',
        ];

        $requestedKey = (string) $request->query('instance', '');
        if ($requestedKey !== '' && isset($targets[$requestedKey])) {
            $activeTarget = $targets[$requestedKey];
        } else {
            // Par défaut : premier dossier existant avec des mods, sinon racine.
            $activeTarget = collect($targets)->first(fn ($t) => $t['exists'] && $t['count'] > 0) ?? $targets['root'];
        }

        $jarFiles = $activeTarget['exists'] ? (glob($activeTarget['dir'] . '/*.jar') ?: []) : [];
        sort($jarFiles, SORT_NATURAL | SORT_FLAG_CASE);
        $modsData = [];

        foreach ($jarFiles as $jarFile) {
            $modsData[] = [
                'file'        => basename($jarFile),
                'name'        => basename($jarFile),
                'size'        => @filesize($jarFile) ?: 0,
                'description' => '',
                'icon'        => '',
                'optional'    => 0,
            ];
        }

        $optionalMods = OptionsMods::where('optional', 1)->orderBy('instance')->orderBy('name')->get();
        $selectedModId = $request->input('selectedMod', null);

        $instances = $servers
            ->filter(fn ($s) => !empty($s->instance_slug))
            ->map(fn ($s) => ['slug' => $s->instance_slug, 'name' => $s->server_name])
            ->values();

        return view('admin.mods', compact('modsData', 'optionalMods', 'selectedModId', 'instances', 'targets', 'activeTarget'));
    }

    public function updateOptionalMod(Request $request)
    {
        $request->validate([
            'mod_id'               => 'required|integer|exists:mods,id',
            'optional_name'        => 'required|string|max:150',
            'optional_description' => 'nullable|string|max:1000',
            'optional_recommended' => 'nullable|boolean',
            'optional_image'       => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'optional_instance'    => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
        ]);

        $mod = OptionsMods::findOrFail($request->mod_id);
        $mod->name = $request->optional_name;
        $mod->description = $request->optional_description;
        $mod->recommended = $request->has('optional_recommended') ? 1 : 0;
        $mod->instance = $request->filled('optional_instance') ? $request->optional_instance : null;

        if ($request->hasFile('optional_image')) {
            if ($mod->icon && Storage::disk('public')->exists($mod->icon)) {
                Storage::disk('public')->delete($mod->icon);
            }
            $mod->icon = $request->file('optional_image')->store('mod_icon', 'public');
        }

        $mod->save();

        return redirect()->back()->with('success', __('messages.flash.mod_updated'));
    }

    public function deleteOptionalMod($id)
    {
        try {
            $mod = OptionsMods::findOrFail($id);
            $mod->delete();

            return redirect()->back()->with('success', __('messages.flash.mod_deleted'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', __('messages.flash.mod_delete_error') . ' ' . $e->getMessage());
        }
    }

    public function addOptionalMod(Request $request)
    {
        $request->validate([
            // Nom de fichier simple : le launcher le concatène au dossier mods/ (pas de séparateur ni de « .. »).
            'file'        => ['required', 'string', 'max:255', 'not_regex:/[\/\\\\]|\.\./'],
            'name'        => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'instance'    => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
        ]);

        $mod = new OptionsMods();
        $mod->file = $request->file;
        $mod->name = $request->name;
        $mod->description = $request->description;
        $mod->optional = 1;
        $mod->instance = $request->filled('instance') ? $request->instance : null;
        $mod->save();

        return redirect()->back()->with('success', __('messages.flash.mod_added'));
    }

    public function getOptionalModDetails($id)
    {
        $mod = OptionsMods::find($id);
        if (!$mod) {
            return response()->json(['error' => __('messages.flash.mod_not_found')], 404);
        }
        return response()->json($mod);
    }
}

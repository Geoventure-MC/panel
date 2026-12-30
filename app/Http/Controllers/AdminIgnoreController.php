<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OptionsIgnore;
use App\Support\ModpackExplorer;
use Illuminate\Http\Request;

class AdminIgnoreController extends Controller
{
    public function index(Request $request)
    {
        $folders = OptionsIgnore::all();

        $ignoreOptions = OptionsIgnore::first();

        $text = fn ($v) => is_string($v) ? $v : '';
        $root = $text($request->query('racine'));
        $dir = $text($request->query('dossier'));
        $listing = ModpackExplorer::folders($root, $dir);
        // Sans dossier data/ (aucun envoi), la page reste affichable ; une demande hors du modpack est refusée.
        abort_if($listing === null && ($root !== '' || $dir !== ''), 404);

        $explorer = [
            'roots' => ModpackExplorer::roots(),
            'root' => $root,
            'dir' => $dir,
            'paths' => $listing['paths'] ?? [],
            'hidden' => $listing['hidden'] ?? 0,
            'checked' => $folders->map(fn ($f) => trim((string) $f->folder_name, '/'))->all(),
        ];

        return view('admin.ignore', compact('folders', 'ignoreOptions', 'explorer'));
    }

    /** Cases de l'explorateur : seuls les dossiers affichés ET encore présents sont ajoutés ou retirés. */
    public function sync(Request $request)
    {
        $data = $request->validate([
            'racine' => 'nullable|string|max:100',
            'dossier' => 'nullable|string|max:500',
            'listed' => 'required|array|max:' . ModpackExplorer::MAX,
            'listed.*' => 'string|max:255',
            'checked' => 'nullable|array|max:' . ModpackExplorer::MAX,
            'checked.*' => 'string|max:255',
        ]);
        $root = (string) ($data['racine'] ?? '');
        $dir = (string) ($data['dossier'] ?? '');
        $listing = ModpackExplorer::folders($root, $dir);
        abort_if($listing === null, 404);

        $rows = OptionsIgnore::all()->groupBy(fn ($f) => trim((string) $f->folder_name, '/'));
        $added = $removed = [];
        foreach (array_intersect($listing['paths'], $data['listed']) as $path) {
            $checked = in_array($path, $data['checked'] ?? [], true);
            if ($checked && !$rows->has($path)) {
                OptionsIgnore::create(['folder_name' => $path]);
                $added[] = $path;
            } elseif (!$checked && $rows->has($path)) {
                $rows[$path]->each->delete();
                $removed[] = $path;
            }
        }

        AuditLog::record('ignore.explorer', null, array_filter(['ajoutes' => $added, 'retires' => $removed]));

        return redirect()->route('admin.ignore', array_filter(['racine' => $root, 'dossier' => $dir]))
            ->with('success', __('messages.flash.ignore_updated'));
    }

    public function store(Request $request)
    {
        $request->validate(['ignored_folders' => 'nullable|string|max:2000']);

        $ignoreOptions = OptionsIgnore::first();

        if ($ignoreOptions) {
            $ignoreOptions->save();
        }

        if ($request->input('ignored_folders')) {
            $folders = explode(',', $request->input('ignored_folders'));
            foreach ($folders as $folder) {
                $folder = trim($folder);
                if ($folder !== '') {
                    OptionsIgnore::create(['folder_name' => $folder]);
                }
            }
        }

        AuditLog::record('ignore.update');

        return redirect()->route('admin.ignore')->with('success', __('messages.flash.ignore_updated'));
    }

    public function destroyFolder($id)
    {
        $folder = OptionsIgnore::findOrFail($id);
        $folder->delete();
        AuditLog::record('ignore.folder.delete', $folder);
        return redirect()->route('admin.ignore')->with('success', __('messages.flash.ignore_deleted'));
    }
}

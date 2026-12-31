<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\UiLayout;
use App\Support\LauncherLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** UI Studio : compose l'apparence du launcher, l'essaie sur le canal Test, puis la publie à tous. */
class AdminUiStudioController extends Controller
{
    private const MAX_BYTES = 60000;

    public function show()
    {
        $draft = UiLayout::latestFor(UiLayout::DRAFT);
        $stable = UiLayout::latestFor(UiLayout::STABLE);

        return view('admin.ui-studio', [
            'layout' => LauncherLayout::normalize($draft?->data ?? $stable?->data),
            'versions' => $this->versions(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $layout = $this->layout($request);
        $draft = UiLayout::latestFor(UiLayout::DRAFT) ?? new UiLayout(['cible' => UiLayout::DRAFT]);
        $draft->fill(['data' => $layout, 'user_id' => $request->user()->id])->save();
        AuditLog::record('ui_studio.draft', $draft);

        return response()->json(['layout' => $layout, 'versions' => $this->versions()]);
    }

    public function publish(Request $request): JsonResponse
    {
        $input = $request->validate([
            'cible' => 'required|in:' . UiLayout::TEST . ',' . UiLayout::STABLE,
            'note' => 'nullable|string|max:120',
        ]);
        $layout = $this->layout($request);
        if ($problems = LauncherLayout::problems($layout)) {
            throw ValidationException::withMessages(['layout' => array_map(fn ($p) => __("messages.studio.problems.$p"), $problems)]);
        }

        return $this->release($request, $input['cible'], $layout, (string) ($input['note'] ?? ''));
    }

    /** Retour à l'apparence d'origine du launcher. */
    public function reset(Request $request): JsonResponse
    {
        $input = $request->validate(['cible' => 'required|in:' . UiLayout::TEST . ',' . UiLayout::STABLE]);

        return $this->release($request, $input['cible'], null, __('messages.studio.original'));
    }

    /** Contenu d'une ancienne version, à recharger dans l'éditeur : rien n'est publié. */
    public function version(int $id): JsonResponse
    {
        return response()->json(['layout' => LauncherLayout::normalize(UiLayout::findOrFail($id)->data)]);
    }

    public function image(Request $request): JsonResponse
    {
        // Pas de SVG : il peut contenir du script et le dossier est public.
        $request->validate(['image' => 'required|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=4096,max_height=4096']);
        $path = $request->file('image')->store('ui-studio', 'public');
        AuditLog::record('ui_studio.image', null, ['fichier' => $path]);
        $url = asset('storage/' . $path);

        // Le launcher n'accepte que le https : derrière un proxy, l'adresse peut être vue en http.
        return response()->json(['url' => preg_replace('#^http://#i', 'https://', $url)]);
    }

    private function release(Request $request, string $cible, ?array $layout, string $note): JsonResponse
    {
        $row = UiLayout::publish($cible, $layout, $request->user()->id, $note);
        AuditLog::record("ui_studio.publish.$cible", $row, array_filter(['note' => $note]));

        return response()->json(['layout' => LauncherLayout::normalize($layout), 'versions' => $this->versions()]);
    }

    private function layout(Request $request): array
    {
        $raw = $request->input('layout');
        if (!is_array($raw) || ($raw['version'] ?? null) !== LauncherLayout::VERSION || strlen((string) json_encode($raw)) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['layout' => __('messages.studio.invalid')]);
        }

        // json → tableau PHP : les objets vides redeviennent des objets à l'enregistrement.
        return json_decode((string) json_encode(LauncherLayout::normalize($raw)), true);
    }

    private function versions(): array
    {
        $liveStable = UiLayout::latestFor(UiLayout::STABLE)?->id;
        $lastTest = UiLayout::latestFor(UiLayout::TEST)?->id;

        return UiLayout::with('user')->where('cible', '!=', UiLayout::DRAFT)->orderByDesc('id')->limit(UiLayout::KEEP)->get()
            ->map(fn (UiLayout $v) => [
                'id' => $v->id, 'cible' => $v->cible, 'note' => $v->note, 'origine' => $v->data === null,
                'auteur' => $v->user?->name ?? '—', 'date' => $v->created_at?->format('d/m/Y H:i'),
                'en_ligne' => $v->id === $liveStable || ($v->id === $lastTest && $lastTest > (int) $liveStable),
            ])->all();
    }
}

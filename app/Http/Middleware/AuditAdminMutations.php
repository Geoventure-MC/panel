<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filet de sécurité du journal d'audit : toute modification réussie dans l'administration laisse une trace, même si le
 * contrôleur n'en écrit pas. On garde les NOMS des champs envoyés, jamais leurs valeurs (mots de passe, jetons).
 */
class AuditAdminMutations
{
    /** Attribut de requête posé par {@see AuditLog::record()} : évite une seconde ligne pour la même action. */
    public const RECORDED = 'audit_recorded';

    private const MAX_PATHS = 20;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || $request->attributes->get(self::RECORDED) || !$this->succeeded($request, $response)) {
            return $response;
        }

        try {
            $name = (string) ($request->route()?->getName() ?? $request->path());
            $isFile = str_starts_with($name, 'fm.');
            AuditLog::record(
                $isFile ? 'files.' . substr($name, 3) : 'auto.' . $name,
                null,
                $isFile ? $this->files($request) : $this->fields($request)
            );
        } catch (\Throwable $e) {
            // L'action est déjà faite : un journal en panne ne doit pas la faire passer pour un échec.
            Log::warning('Journal d\'audit indisponible : ' . $e->getMessage());
        }

        return $response;
    }

    /** Un formulaire refusé répond aussi par une redirection, et le gestionnaire de fichiers répond 200 même en échec. */
    private function succeeded(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }

        $flashed = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
        if (in_array('errors', $flashed, true) || in_array('error', $flashed, true)) {
            return false;
        }

        $body = json_decode((string) $response->getContent(), true);
        $status = is_array($body) ? ($body['result']['status'] ?? null) : null;

        return !in_array($status, ['danger', 'warning', 'error'], true);
    }

    /** @return array<string, mixed> */
    private function fields(Request $request): array
    {
        $params = [];
        foreach ($request->route()?->parameters() ?? [] as $key => $value) {
            $params[$key] = $value instanceof Model ? $value->getKey() : $this->text($value);
        }

        return array_filter([
            'route'  => $params,
            'champs' => array_values(array_diff(array_keys($request->all()), ['_token', '_method'])),
        ]);
    }

    /**
     * Chemins touchés dans le gestionnaire de fichiers, jamais le contenu.
     *
     * @return array<string, mixed>
     */
    private function files(Request $request): array
    {
        $out = [];
        $labels = [
            'disk' => 'disque', 'path' => 'dossier', 'name' => 'nom', 'type' => 'type',
            'oldName' => 'ancien', 'newName' => 'nouveau', 'folder' => 'vers',
        ];
        foreach ($labels as $input => $label) {
            $out[$label] = $this->text($request->input($input));
        }

        $paths = [];
        foreach ((array) $request->input('items', []) as $item) {
            $paths[] = $this->text(is_array($item) ? ($item['path'] ?? null) : $item);
        }
        foreach (['clipboard.directories', 'clipboard.files', 'elements.directories', 'elements.files'] as $list) {
            foreach ((array) $request->input($list, []) as $path) {
                $paths[] = $this->text($path);
            }
        }
        foreach ($request->allFiles() as $uploaded) {
            foreach (is_array($uploaded) ? $uploaded : [$uploaded] as $file) {
                $paths[] = $file instanceof UploadedFile ? $this->text($file->getClientOriginalName()) : null;
            }
        }

        $paths = array_values(array_filter($paths));
        $out['nombre'] = count($paths) ?: null;
        $out['fichiers'] = array_slice($paths, 0, self::MAX_PATHS);

        return array_filter($out);
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && $value !== '' ? mb_substr((string) $value, 0, 255) : null;
    }
}

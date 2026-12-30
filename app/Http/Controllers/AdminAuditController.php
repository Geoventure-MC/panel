<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AdminAuditController extends Controller
{
    public function index(Request $request)
    {
        [$action, $userId] = $this->filters($request);

        $logs = $this->filtered($action, $userId)
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        // Listes pour les filtres (distinctes).
        $actions = AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('admin.audit', compact('logs', 'actions', 'users', 'action', 'userId'));
    }

    /** Export CSV avec les filtres de l'écran : lu par lots, formules neutralisées. Rien n'est effacé. */
    public function export(Request $request)
    {
        [$action, $userId] = $this->filters($request);
        // Borne posée avant de tracer l'export : le fichier ne contient que ce qui existait à la demande.
        $last = (int) AuditLog::max('id');
        AuditLog::record('audit.export', null, array_filter(['action' => $action, 'user_id' => $userId]));

        $query = $this->filtered($action, $userId)->where('id', '<=', $last);
        $safe = fn ($s) => (is_string($s) && $s !== '' && strpbrk($s[0], "=+-@\t\r\n") !== false) ? "'" . $s : $s;
        $head = array_map(fn ($k) => __('messages.audit.' . $k), ['date', 'user', 'action', 'target', 'details', 'ip']);

        return response()->streamDownload(function () use ($query, $safe, $head) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // Échappement vide : seuls les guillemets doublés délimitent les cellules.
            fputcsv($out, ['#', ...$head], ';', '"', '');
            foreach ($query->lazyByIdDesc(500) as $log) {
                fputcsv($out, array_map($safe, [
                    $log->id,
                    $log->created_at?->format('d/m/Y H:i:s'),
                    $log->user?->name ?? ($log->changes['actor'] ?? ''),
                    $log->action,
                    $log->target,
                    $log->changes ? json_encode($log->changes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
                    $log->ip,
                ]), ';', '"', '');
            }
            fclose($out);
        }, 'geoventure-audit-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: ?string, 1: ?string} action et compte demandés */
    private function filters(Request $request): array
    {
        $text = fn ($v) => is_string($v) && $v !== '' ? $v : null;

        return [$text($request->query('action')), $text($request->query('user_id'))];
    }

    private function filtered(?string $action, ?string $userId)
    {
        return AuditLog::with('user')
            ->when($action, fn($q) => $q->where('action', $action))
            ->when($userId, fn($q) => $q->where('user_id', $userId));
    }
}

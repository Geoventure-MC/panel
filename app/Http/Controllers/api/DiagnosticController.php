<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\LauncherDiagnostic;
use Illuminate\Http\Request;

class DiagnosticController extends Controller
{
    /** Taille maximale d'un rapport (octets). */
    public const MAX_REPORT = 300_000;

    /**
     * Reçoit un rapport de diagnostic du launcher : { launcherVersion, instance, os, report, short_id? }.
     * Public (le joueur n'a pas de compte panel) : limité en débit par la route et en taille ici.
     */
    public function store(Request $request)
    {
        $report = $request->input('report');
        if (! is_string($report) || trim($report) === '' || strlen($report) > self::MAX_REPORT) {
            return response()->json(['ok' => false], 422);
        }
        $text = fn ($v, int $max) => is_scalar($v) ? mb_substr((string) $v, 0, $max) : null;
        $ipHash = $request->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null;

        // Un même PC ne remplit pas la table : 5 rapports par jour au plus.
        if ($ipHash && LauncherDiagnostic::where('ip_hash', $ipHash)->where('created_at', '>=', now()->subDay())->count() >= 5) {
            return response()->json(['ok' => false, 'reason' => 'too_many'], 429);
        }

        // Facultatif : un identifiant absent ou mal formé ne refuse pas le rapport (anciens launchers).
        $shortId = $request->input('short_id');
        $shortId = is_string($shortId) && preg_match(LauncherDiagnostic::SHORT_ID, $shortId) ? $shortId : null;
        $report = self::maskIps($report);

        LauncherDiagnostic::create([
            'short_id'         => $shortId,
            'launcher_version' => $text($request->input('launcherVersion'), 64),
            'instance'         => $text($request->input('instance'), 64),
            'os'               => $text($request->input('os'), 64),
            'summary'          => self::summarize($report),
            'report'           => $report,
            'ip_hash'          => $ipHash,
        ]);
        LauncherDiagnostic::where('created_at', '<', now()->subDays(LauncherDiagnostic::KEEP_DAYS))->delete();

        return response()->json(['ok' => true]);
    }

    /** Masque les adresses IPv4 et IPv6 ; les heures, adresses MAC et noms « Classe::méthode » restent. */
    public static function maskIps(string $text): string
    {
        // Longueurs bornées : une adresse tient en 45 caractères, et le coût reste proportionnel à la taille du rapport.
        $text = preg_replace_callback('/(?<![0-9A-Za-z_])[0-9A-Fa-f]{0,4}+:[0-9A-Fa-f:.]{1,60}+(?![0-9A-Za-z_])/', function (array $m) {
            // Ponctuation de fin de phrase ou de ligne (« … 2001:db8::1: délai »).
            $ip = rtrim($m[0], '.');
            if (str_ends_with($ip, ':') && !str_ends_with($ip, '::')) {
                $ip = substr($ip, 0, -1);
            }

            return ctype_xdigit(str_replace([':', '.'], '', $ip)) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
                ? '[ip]' . substr($m[0], strlen($ip))
                : $m[0];
        }, $text) ?? '';
        // Un numéro de version à quatre nombres précédé d'un nom (« mod-15.2.0.27.jar ») n'est pas une adresse.
        $octet = '(?:25[0-5]|2[0-4]\d|1?\d?\d)';

        return preg_replace('/(?<![\d.])(?<![A-Za-z0-9_]-)(?:' . $octet . '\.){3}' . $octet . '(?!\d|\.\d|\+|\.jar)/', '[ip]', $text) ?? '';
    }

    /** Résumé en une ligne : joueur, cause de plantage reconnue ou erreurs de connexion. */
    public static function summarize(string $report): string
    {
        $parts = [];
        if (preg_match('/^Joueur : (.+)$/m', $report, $m)) {
            $parts[] = trim($m[1]);
        }
        if (preg_match('/Plantage analysé : ([^—\n]+)/u', $report, $m)) {
            $parts[] = trim($m[1]);
        } elseif (preg_match('/OutOfMemoryError|EXCEPTION_ACCESS_VIOLATION|Missing or unsupported mandatory dependencies|GLFW error/', $report, $m)) {
            $parts[] = $m[0];
        }
        if (preg_match_all('/^(\S+) : ÉCHEC/mu', $report, $m) && $m[1]) {
            $parts[] = 'injoignable : ' . implode(', ', array_unique($m[1]));
        }
        return mb_substr(implode(' · ', $parts) ?: 'Rapport sans erreur reconnue', 0, 255);
    }
}

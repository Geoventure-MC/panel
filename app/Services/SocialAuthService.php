<?php

namespace App\Services;

use App\Models\OptionsAzuriom;
use App\Models\OptionsGeneral;
use App\Models\OptionsServer;
use App\Models\SocialProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Vérifie l'identité d'un joueur du launcher à partir de son jeton Azuriom.
 *
 * Sécurité anti-SSRF : seul un site déclaré dans le panel (options_server,
 * options_azuriom ou options_general) peut être interrogé pour /api/auth/verify.
 * Le résultat valide est mis en cache 5 minutes par empreinte SHA-256 (site|jeton).
 * Le jeton ne part qu'en HTTPS et ne suit aucune redirection.
 */
class SocialAuthService
{
    private const CACHE_TTL_SECONDS = 300;
    /** Site en panne ou saturé : une vérification réussie depuis moins d'une heure reste acceptée. */
    private const STALE_TTL_SECONDS = 3600;

    /**
     * Retourne les sites Azuriom autorisés indexés par hôte normalisé.
     *
     * @return array<string, string> host => canonical URL sans slash final
     */
    public function allowedSites(): array
    {
        $candidates = [];

        foreach (OptionsAzuriom::all() as $az) {
            if (!empty($az->url)) {
                $candidates[] = $az->url;
            }
        }
        foreach (OptionsServer::all() as $srv) {
            foreach ([$srv->azauth_url, $srv->site_url] as $u) {
                if (!empty($u)) {
                    $candidates[] = $u;
                }
            }
        }
        $general = OptionsGeneral::first();
        if ($general && !empty($general->azuriom_url)) {
            $candidates[] = $general->azuriom_url;
        }

        $allowed = [];
        foreach ($candidates as $raw) {
            $norm = $this->canonicalUrl($raw);
            if ($norm === null) {
                continue;
            }
            $host = OptionsServer::hostOf($norm);
            if ($host !== '' && !isset($allowed[$host])) {
                $allowed[$host] = $norm;
            }
        }

        return $allowed;
    }

    /**
     * Résout un site demandé par le launcher contre la liste blanche du panel.
     * Renvoie null si le site n'est pas configuré sur le panel (anti-SSRF).
     */
    public function resolveAllowedSite(?string $rawSite): ?string
    {
        $allowed = $this->allowedSites();
        if (empty($allowed)) {
            return null;
        }

        $raw = trim((string) $rawSite);
        if ($raw === '') {
            // Repli uniquement sur le premier site principal si aucun en-tête fourni.
            return reset($allowed) ?: null;
        }

        $host = OptionsServer::hostOf($raw);
        if ($host === '' || !isset($allowed[$host])) {
            return null;
        }

        return $allowed[$host];
    }

    /**
     * Vérifie le jeton auprès du site Azuriom autorisé et synchronise le SocialProfile.
     *
     * @return array{ok: true, profile: SocialProfile}|array{ok: false, status: int, error: string}
     */
    public function authenticate(?string $rawSite, ?string $token): array
    {
        $token = trim((string) $token);
        if ($token === '' || strlen($token) > 512) {
            return ['ok' => false, 'status' => 401, 'error' => 'Jeton de session manquant.'];
        }

        $siteUrl = $this->resolveAllowedSite($rawSite);
        if ($siteUrl === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'Site d’authentification non autorisé sur ce panel.'];
        }

        $host = OptionsServer::hostOf($siteUrl);
        $cacheKey = 'social_auth:' . hash('sha256', $siteUrl . '|' . $token);
        $verified = Cache::get($cacheKey);

        if (!is_array($verified)) {
            $response = null;
            try {
                $response = Http::timeout(6)
                    ->withoutRedirecting()
                    ->acceptJson()
                    ->withUserAgent('NexusPanel-SocialAuth/1.0')
                    ->post($siteUrl . '/api/auth/verify', [
                        'access_token' => $token,
                    ]);
            } catch (\Throwable $e) {
                report($e);
            }

            // Panne, limite de débit ou redirection : ce n'est pas la faute du jeton.
            if ($response === null || $response->serverError() || $response->status() === 429 || $response->redirect()) {
                $verified = Cache::get($cacheKey . ':stale');
                if (!is_array($verified)) {
                    return ['ok' => false, 'status' => 503, 'error' => 'Le site ne répond pas. Réessayez dans un instant.'];
                }
                // Une minute de répit pour le site avant de l'interroger de nouveau.
                Cache::put($cacheKey, $verified, 60);
            }
        }

        if (!is_array($verified)) {
            if (!$response->successful()) {
                Cache::forget($cacheKey . ':stale');
                return ['ok' => false, 'status' => 401, 'error' => 'Session Azuriom invalide ou expirée.'];
            }

            $payload = $response->json();
            if (!is_array($payload) || empty($payload['username'])) {
                return ['ok' => false, 'status' => 401, 'error' => 'Réponse d’authentification invalide.'];
            }

            if (!empty($payload['banned'])) {
                Cache::forget($cacheKey . ':stale');
                return ['ok' => false, 'status' => 403, 'error' => 'Ce compte est banni.'];
            }

            $verified = [
                'id'       => max(0, (int) ($payload['id'] ?? 0)),
                'username' => trim((string) $payload['username']),
            ];

            Cache::put($cacheKey, $verified, self::CACHE_TTL_SECONDS);
            Cache::put($cacheKey . ':stale', $verified, self::STALE_TTL_SECONDS);
        }

        $username = mb_substr($verified['username'], 0, 64, 'UTF-8');
        $azId = (int) $verified['id'];
        $accountKey = $azId > 0
            ? ($host . '#' . $azId)
            : ($host . '#u:' . strtolower(preg_replace('/[^A-Za-z0-9._-]/', '_', $username)));

        $skinUrl = $siteUrl . '/api/skin-api/avatars/face/' . rawurlencode($username);

        $profile = SocialProfile::updateOrCreate(
            ['account_key' => $accountKey],
            [
                'site_host'       => $host,
                'azuriom_user_id' => $azId,
                'username'        => $username,
                'username_lower'  => mb_strtolower($username, 'UTF-8'),
                'skin_url'        => $skinUrl,
            ]
        );

        return ['ok' => true, 'profile' => $profile];
    }

    private function canonicalUrl(string $raw): ?string
    {
        $parts = parse_url(trim($raw));
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (!$scheme === 'https') {
            return null;
        }
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        return $scheme . '://' . $host . $port . $path;
    }
}

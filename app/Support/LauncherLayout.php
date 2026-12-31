<?php

namespace App\Support;

/**
 * Apparence du launcher composée dans l'UI Studio.
 *
 * Liste blanche stricte : tout ce qui n'est pas décrit ici est jeté. Le launcher refait les mêmes contrôles de son côté
 * (frontend/ui-layout.js, dépôt Launcher-v3) : garder les deux fichiers d'accord.
 */
class LauncherLayout
{
    public const VERSION = 1;

    public const DEFAULT_ZONES = [
        'haut' => ['actualite', 'raccourcis'],
        'principal' => ['decouvrir', 'articles'],
        'cote' => ['serveur', 'affluence', 'video', 'merveille', 'evenements', 'installation'],
    ];

    /** Porte « Rejoindre le serveur » : jamais masqué. */
    public const LOCKED = ['serveur'];

    public const NAV_HIDEABLE = ['profile', 'perf', 'diag', 'console'];

    /** Textes remplaçables et longueur maximale. */
    public const TEXTS = [
        'login_title' => 60, 'login_text' => 160, 'play' => 14, 'join' => 40,
        'raccourcis' => 40, 'decouvrir' => 40, 'articles' => 40, 'affluence' => 40, 'video' => 40, 'merveille' => 40,
        'evenements' => 40, 'installation' => 40,
    ];

    public const FONTS = ['poppins', 'systeme', 'serif'];
    public const STYLES = ['carte', 'accent', 'nu'];
    public const MAX_BLOCKS = 24;
    public const MAX_PAGES = 3;
    public const MAX_PAGE_BLOCKS = 12;

    /** Couleurs d'origine du launcher (accent : celui du serveur choisi, ici Geoventure). */
    public const BASE = [
        'accent' => '#4ade80', 'gold' => '#d6b26e', 'bg' => '#0c1320', 'panel' => '#121c2d', 'text' => '#f3efe6', 'muted' => '#9aa7bc',
    ];

    /** Mise en page nettoyée, toujours complète. Une entrée illisible donne l'apparence d'origine. */
    public static function normalize(mixed $raw): array
    {
        $src = is_array($raw) && ($raw['version'] ?? null) === self::VERSION ? $raw : [];

        $t = self::map($src['theme'] ?? null);
        $theme = [];
        foreach (array_keys(self::BASE) as $key) {
            $theme[$key] = self::color($t[$key] ?? null);
        }
        $theme['radius'] = self::number($t['radius'] ?? null, 0, 28);
        $theme['font'] = in_array($t['font'] ?? null, self::FONTS, true) ? $t['font'] : 'poppins';
        $theme['image'] = self::https($t['image'] ?? null);
        $theme['image_opacity'] = self::number($t['image_opacity'] ?? null, 0, 60) ?? 18;
        $theme['glow'] = ($t['glow'] ?? true) !== false;

        $blocks = [];
        foreach (array_slice(self::map($src['blocks'] ?? null), 0, self::MAX_BLOCKS, true) as $id => $b) {
            if (!preg_match('/^c_[a-z0-9]{4,12}$/D', (string) $id) || !is_array($b)) {
                continue;
            }
            $block = [
                'title' => self::text($b['title'] ?? null, 60),
                'text' => self::text($b['text'] ?? null, 600),
                'icon' => self::icon($b['icon'] ?? null, ''),
                'image' => self::https($b['image'] ?? null),
                'button' => self::text($b['button'] ?? null, 40),
                'url' => self::https($b['url'] ?? null),
                'style' => in_array($b['style'] ?? null, self::STYLES, true) ? $b['style'] : 'carte',
                'half' => ($b['half'] ?? false) === true,
            ];
            if ($block['title'] !== '' || $block['text'] !== '' || $block['image'] || ($block['button'] !== '' && $block['url'])) {
                $blocks[$id] = $block;
            }
        }

        $h = self::map($src['home'] ?? null);
        $builtin = array_merge(...array_values(self::DEFAULT_ZONES));
        $placed = [];
        $take = function (mixed $ids, int $max, callable $allowed) use (&$placed): array {
            $out = [];
            foreach (is_array($ids) ? $ids : [] as $id) {
                if (count($out) < $max && is_string($id) && !isset($placed[$id]) && $allowed($id)) {
                    $placed[$id] = true;
                    $out[] = $id;
                }
            }

            return $out;
        };
        $rawZones = self::map($h['zones'] ?? null);
        $zones = [];
        foreach (array_keys(self::DEFAULT_ZONES) as $zone) {
            $zones[$zone] = $take($rawZones[$zone] ?? null, 40, fn ($id) => in_array($id, $builtin, true) || isset($blocks[$id]));
        }
        foreach (self::DEFAULT_ZONES as $zone => $ids) {
            foreach ($ids as $id) {
                if (!isset($placed[$id])) {
                    $placed[$id] = true;
                    $zones[$zone][] = $id;
                }
            }
        }

        $n = self::map($src['nav'] ?? null);
        $texts = [];
        foreach (self::TEXTS as $key => $max) {
            $value = self::text(self::map($src['texts'] ?? null)[$key] ?? null, $max);
            if ($value !== '') {
                $texts[$key] = $value;
            }
        }

        $pages = [];
        foreach (is_array($src['pages'] ?? null) ? $src['pages'] : [] as $p) {
            if (count($pages) >= self::MAX_PAGES) {
                break;
            }
            $id = is_array($p) && is_string($p['id'] ?? null) ? $p['id'] : '';
            $title = is_array($p) ? self::text($p['title'] ?? null, 30) : '';
            if (!preg_match('/^p_[a-z0-9]{4,12}$/D', $id) || isset($pages[$id]) || $title === '') {
                continue;
            }
            $pages[$id] = [
                'id' => $id, 'title' => $title, 'icon' => self::icon($p['icon'] ?? null, 'document-text'),
                'blocks' => $take($p['blocks'] ?? null, self::MAX_PAGE_BLOCKS, fn ($b) => isset($blocks[$b])),
            ];
        }

        return [
            'version' => self::VERSION,
            'theme' => $theme,
            'home' => [
                'side' => ($h['side'] ?? null) === 'gauche' ? 'gauche' : 'droite',
                'side_width' => self::number($h['side_width'] ?? null, 260, 420) ?? 324,
                'zones' => $zones,
                'hidden' => self::subset($h['hidden'] ?? null, array_diff($builtin, self::LOCKED)),
            ],
            'nav' => [
                'side' => ($n['side'] ?? null) === 'droite' ? 'droite' : 'gauche',
                'hidden' => self::subset($n['hidden'] ?? null, self::NAV_HIDEABLE),
            ],
            'texts' => (object) $texts,
            'blocks' => (object) $blocks,
            'pages' => array_values($pages),
        ];
    }

    /**
     * Raisons de refuser la publication : le launcher ignorerait ces couleurs, autant le dire avant.
     *
     * @return list<string> clés de traduction sous messages.studio.problems
     */
    public static function problems(array $layout): array
    {
        $c = self::BASE;
        foreach (array_keys(self::BASE) as $key) {
            $c[$key] = $layout['theme'][$key] ?? null ?: $c[$key];
        }
        $problems = [];
        if (self::luminance($c['bg']) > 0.12 || self::luminance($c['panel']) > 0.12) {
            $problems[] = 'dark';
        }
        foreach (['text' => 4.5, 'muted' => 4.5, 'accent' => 3, 'gold' => 3] as $key => $min) {
            if (self::contrast($c[$key], $c['bg']) < $min || self::contrast($c[$key], $c['panel']) < $min) {
                $problems[] = $key;
            }
        }

        return $problems;
    }

    private static function map(mixed $v): array
    {
        return is_array($v) && !($v !== [] && array_is_list($v)) ? $v : [];
    }

    private static function subset(mixed $v, array $allowed): array
    {
        return is_array($v) ? array_values(array_unique(array_filter($v, fn ($id) => is_string($id) && in_array($id, $allowed, true)))) : [];
    }

    private static function text(mixed $v, int $max): string
    {
        if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
            return '';
        }
        // Caractères de contrôle (sauf le retour à la ligne) et inversions de sens d'écriture.
        $clean = preg_replace('/[\x{00}-\x{09}\x{0B}-\x{1F}\x{7F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $v);

        return mb_substr(trim((string) $clean), 0, $max);
    }

    private static function color(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-f]{6}$/iD', $v) ? strtolower($v) : null;
    }

    private static function icon(mixed $v, string $fallback): string
    {
        return is_string($v) && preg_match('/^[a-z0-9-]{2,40}$/D', $v) ? $v : $fallback;
    }

    private static function number(mixed $v, int $min, int $max): ?int
    {
        return is_int($v) || (is_float($v) && is_finite($v)) ? (int) min($max, max($min, round($v))) : null;
    }

    private static function https(mixed $v): ?string
    {
        if (!is_string($v) || strlen($v) > 500 || !filter_var($v, FILTER_VALIDATE_URL)) {
            return null;
        }
        $u = parse_url($v);

        return strtolower($u['scheme'] ?? '') === 'https' && !isset($u['user']) && !isset($u['pass']) ? $v : null;
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function ($part) {
            $s = hexdec($part) / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}

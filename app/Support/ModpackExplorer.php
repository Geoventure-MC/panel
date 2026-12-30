<?php

namespace App\Support;

use App\Models\OptionsServer;

/**
 * Lecture des dossiers du modpack (storage/app/public/data), un niveau à la fois, sans jamais en sortir.
 * La « racine » est data/ ou le dossier d'une instance : les chemins renvoyés sont relatifs à elle, comme ceux que
 * le launcher compare à la liste « ignored ».
 */
class ModpackExplorer
{
    /** Au-delà, le formulaire dépasserait le nombre de champs accepté par PHP (max_input_vars). */
    public const MAX = 400;

    public static function base(): string
    {
        return storage_path('app/public/data');
    }

    /** @return list<string> '' (data/) puis les dossiers d'instance présents */
    public static function roots(): array
    {
        $names = ['test'];
        foreach (OptionsServer::all() as $server) {
            $names[] = $server->modpack_folder;
            $names[] = $server->test_modpack_folder;
        }

        $roots = [''];
        foreach ($names as $name) {
            // Même nettoyage que le manifeste /data.
            $name = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $name);
            if ($name !== '' && !in_array($name, $roots, true) && self::inside(self::base() . '/' . $name) !== null) {
                $roots[] = $name;
            }
        }

        return $roots;
    }

    /**
     * Sous-dossiers directs de `$dir` dans la racine `$root`, ou null si la demande sort du modpack.
     *
     * @return array{paths: list<string>, hidden: int}|null
     */
    public static function folders(string $root, string $dir): ?array
    {
        $segments = $dir === '' ? [] : explode('/', $dir);
        foreach ($segments as $segment) {
            if (in_array($segment, ['', '.', '..'], true) || strpbrk($segment, "\\\0") !== false) {
                return null;
            }
        }
        if (!in_array($root, self::roots(), true)) {
            return null;
        }

        $real = self::inside(implode('/', array_filter([self::base(), $root, $dir], fn ($p) => $p !== '')));
        if ($real === null) {
            return null;
        }

        $paths = [];
        foreach (scandir($real) ?: [] as $name) {
            // Un lien qui pointe hors du modpack n'est pas listé.
            if ($name !== '.' && $name !== '..' && !str_contains($name, '\\') && self::inside($real . '/' . $name) !== null) {
                $paths[] = $dir === '' ? $name : $dir . '/' . $name;
            }
        }
        natcasesort($paths);

        return ['paths' => array_slice(array_values($paths), 0, self::MAX), 'hidden' => max(0, count($paths) - self::MAX)];
    }

    /** Chemin réel d'un dossier situé sous data/ (liens résolus), sinon null. */
    private static function inside(string $path): ?string
    {
        $base = realpath(self::base());
        $real = realpath($path);
        if ($base === false || $real === false || !is_dir($real)) {
            return null;
        }

        return $real === $base || str_starts_with($real, $base . DIRECTORY_SEPARATOR) ? $real : null;
    }
}

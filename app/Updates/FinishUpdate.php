<?php

namespace App\Updates;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Termine une mise à jour à la première page demandée ensuite.
 *
 * UpdateManager remplace les fichiers pendant que l'ancienne version est encore en mémoire : quand Laravel change de
 * version majeure, ses migrations échouent (moitié ancien code, moitié nouveau) et le panel resterait sans ses
 * nouvelles tables. Ici tout le code chargé est le nouveau.
 *
 * Coût en temps normal : lecture de deux petits fichiers.
 */
class FinishUpdate
{
    /** Après un échec, délai avant un nouvel essai. */
    private const RETRY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $this->run();

        return $next($request);
    }

    public function run(): void
    {
        $version = $this->version();
        $marker = $this->marker();
        // Pas encore installé : l'assistant d'installation crée lui-même la base.
        if ($version === null || !is_file(storage_path('installed')) || @file_get_contents($marker) === $version) {
            return;
        }

        $lock = @fopen($marker . '.verrou', 'c+');
        if ($lock === false || !flock($lock, LOCK_EX)) { // les autres pages attendent la fin
            return;
        }
        try {
            $lastFailure = (int) stream_get_contents($lock);
            if (@file_get_contents($marker) === $version || time() - $lastFailure < self::RETRY_SECONDS) {
                return;
            }
            Artisan::call('config:clear');
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
            Artisan::call('cache:clear');
            file_put_contents($marker, $version);
            Log::info("Mise à jour {$version} terminée (migrations et caches).");
        } catch (\Throwable $e) {
            ftruncate($lock, 0);
            rewind($lock);
            fwrite($lock, (string) time());
            Log::error('Fin de mise à jour impossible : ' . $e->getMessage());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Lue dans le fichier et non par config() : une configuration en cache donnerait encore l'ancienne version. */
    private function version(): ?string
    {
        $package = json_decode((string) @file_get_contents(base_path('package.json')), true);

        return is_string($package['version'] ?? null) ? $package['version'] : null;
    }

    private function marker(): string
    {
        return storage_path('app/version-terminee');
    }
}

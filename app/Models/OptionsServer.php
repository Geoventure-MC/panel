<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OptionsServer extends Model
{
    use HasFactory;

    public const DEFAULT_TEST_ROLES = [
        'Admin',
        'Administrateur',
        'Fondateur',
        'Développeur',
        'Dev',
        'Modérateur',
        'Modo',
        'Staff',
        'Testeur',
        'Beta',
        'Bêta-Testeur',
    ];

    protected $table = 'options_server';
    protected $fillable = [
        'server_id',
        'instance_slug',
        'channel',
        'server_name',
        'server_ip',
        'server_port',
        'icon',
        'icon_local',
        'type',
        'minecraft_version',
        'loader_type',
        'loader_build_version',
        'loader_activation',
        'data_folder',
        'theme_color',
        'site_url',
        'azauth_url',
        'news_url',
        'map_url',
        'discord_url',
        'description',
        'allow_fallback_account',
        'geoventure_features',
        'allowed_roles',
        'test_roles',
        'test_ip',
        'test_port',
        'test_data_folder',
        'test_minecraft_version',
        'test_loader_type',
        'test_loader_build_version',
        'is_default'
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'loader_activation' => 'boolean',
        'allow_fallback_account' => 'boolean',
    ];

    /**
     * Résout une instance à partir du slug envoyé par le launcher (?instance=).
     * Tolérant : matche d'abord instance_slug, puis server_id, puis le nom
     * slugifié — pour fonctionner même si l'admin n'a pas encore renseigné de slug.
     */
    public static function resolveInstance(?string $slug): ?self
    {
        if (!$slug) {
            return null;
        }

        $bySlug = static::where('instance_slug', $slug)->first();
        if ($bySlug) {
            return $bySlug;
        }

        $byId = static::where('server_id', $slug)->first();
        if ($byId) {
            return $byId;
        }

        return static::all()->first(function ($server) use ($slug) {
            return \Illuminate\Support\Str::slug($server->server_name) === \Illuminate\Support\Str::slug($slug);
        });
    }

    /**
     * Le sous-dossier modpack effectif de cette instance (data_folder ou slug).
     */
    public function getModpackFolderAttribute(): ?string
    {
        return $this->data_folder ?: $this->instance_slug;
    }

    /**
     * Le sous-dossier modpack pour le canal test (test_data_folder ou <slug>-test).
     */
    public function getTestModpackFolderAttribute(): string
    {
        if (!empty($this->test_data_folder)) {
            return $this->test_data_folder;
        }
        $base = $this->data_folder ?: $this->instance_slug;
        return $base ? ($base . '-test') : 'test';
    }

    /**
     * Liste des grades Azuriom autorisés sur le canal Stable (vide = tous les grades).
     */
    public function getAllowedRolesListAttribute(): array
    {
        return self::parseRolesList($this->allowed_roles, []);
    }

    /**
     * Liste des grades Azuriom autorisés sur le canal Test.
     */
    public function getTestRolesListAttribute(): array
    {
        return self::parseRolesList($this->test_roles, self::DEFAULT_TEST_ROLES);
    }

    public static function parseRolesList(?string $raw, array $default = []): array
    {
        if ($raw === null || trim($raw) === '') {
            return $default;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('trim', $decoded), fn ($r) => $r !== ''));
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($r) => $r !== ''));
    }

    /**
     * Normalise une URL HTTP(S) ou retourne une chaîne vide.
     */
    public static function normalizeUrl(?string $url): string
    {
        $clean = trim((string) $url);
        if ($clean === '') {
            return '';
        }
        return rtrim($clean, '/');
    }

    /**
     * Retourne l'hôte en minuscules d'une URL (sans www.).
     */
    public static function hostOf(?string $url): string
    {
        $host = strtolower((string) parse_url(trim((string) $url), PHP_URL_HOST));
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * URL AzAuth dédiée à cette instance (vide si aucun site propre n'est configuré).
     */
    public function ownAzauthUrl(?OptionsAzuriom $linkedAz = null): string
    {
        return self::normalizeUrl($this->azauth_url ?: ($linkedAz?->url ?: $this->site_url));
    }

    /**
     * URL du site web propre à cette instance.
     * Pour les instances secondaires sans site propre, renvoie "" afin de ne jamais
     * afficher le site Geoventure à la place de Pokéland ou Elandor.
     */
    public function effectiveSiteUrl(?OptionsAzuriom $linkedAz, ?OptionsAzuriom $primaryAz, ?OptionsGeneral $general): string
    {
        $own = self::normalizeUrl($this->site_url ?: ($linkedAz?->url ?: $this->azauth_url));
        if ($own !== '') {
            return $own;
        }
        if ($this->is_default || strtolower((string) $this->instance_slug) === 'geoventure') {
            return self::normalizeUrl($primaryAz?->url ?? $general?->azuriom_url ?? '');
        }
        return '';
    }

    /**
     * URL AzAuth effective pour cette instance (site propre prioritaire, puis repli sur le
     * site principal si le compte principal de repli est autorisé ou pour rétrocompatibilité).
     */
    public function effectiveAzauthUrl(?OptionsAzuriom $linkedAz, ?OptionsAzuriom $primaryAz, ?OptionsGeneral $general): string
    {
        $own = $this->ownAzauthUrl($linkedAz);
        if ($own !== '') {
            return $own;
        }
        return self::normalizeUrl($primaryAz?->url ?? $general?->azuriom_url ?? '');
    }

    /**
     * Indique si l'instance dispose de son propre site (distinct du site principal, ou si c'est l'instance par défaut).
     */
    public function hasOwnSite(?OptionsAzuriom $linkedAz, ?OptionsAzuriom $primaryAz, ?OptionsGeneral $general): bool
    {
        $own = $this->ownAzauthUrl($linkedAz);
        if ($own === '') {
            return (bool) $this->is_default;
        }
        if ($this->is_default) {
            return true;
        }
        $primaryUrl = self::normalizeUrl($primaryAz?->url ?? $general?->azuriom_url ?? '');
        return $primaryUrl === '' || self::hostOf($own) !== self::hostOf($primaryUrl);
    }

    /**
     * URL de base pour les actualités RSS de cette instance (vide si aucun site propre).
     */
    public function effectiveNewsUrl(?OptionsAzuriom $linkedAz, ?OptionsAzuriom $primaryAz, ?OptionsGeneral $general): string
    {
        $explicit = self::normalizeUrl($this->news_url);
        if ($explicit !== '') {
            return $explicit;
        }
        return $this->effectiveSiteUrl($linkedAz, $primaryAz, $general);
    }

    /**
     * URL de la carte du monde propre à cette instance.
     */
    public function effectiveMapUrl(?OptionsGeneral $general): string
    {
        $explicit = self::normalizeUrl($this->map_url);
        if ($explicit !== '') {
            return $explicit;
        }
        if ($this->is_default || strtolower((string) $this->instance_slug) === 'geoventure') {
            return self::normalizeUrl($general?->map_url ?? '');
        }
        return '';
    }

    /**
     * Active les modules propres à Geoventure (Merveille, Factions, Saison, Classement, GeoCoins).
     */
    public function hasGeoventureFeatures(): bool
    {
        if ($this->geoventure_features !== null) {
            return (bool) $this->geoventure_features;
        }
        return (bool) $this->is_default || strtolower((string) $this->instance_slug) === 'geoventure';
    }

    /**
     * Retourne l'URL de l'icône (locale prioritaire sur distante)
     */
    public function getIconUrlAttribute(): ?string
    {
        if ($this->icon_local) {
            return asset('storage/' . $this->icon_local);
        }

        if ($this->icon) {
            $options = OptionsGeneral::first();
            if ($options && $options->azuriom_url) {
                return rtrim($options->azuriom_url, '/') . '/storage/' . ltrim(str_replace('storage/', '', $this->icon), '/');
            }
        }

        return null;
    }
}

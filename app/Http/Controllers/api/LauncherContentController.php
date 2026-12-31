<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\OptionsAzuriom;
use App\Models\OptionsGeneral;
use App\Models\OptionsLauncherContent;
use App\Models\OptionsServer;

class LauncherContentController extends Controller
{
    public function getLauncherContent()
    {
        $rawInstance = trim((string) request()->query('instance', ''));
        $instance = $rawInstance !== '' ? OptionsServer::resolveInstance($rawInstance) : null;
        $slug = $instance
            ? ($instance->instance_slug ?: (string) $instance->server_id)
            : ($rawInstance !== '' ? strtolower($rawInstance) : null);

        $isDefaultInstance = $slug === null
            || ($instance ? (bool) $instance->is_default : strtolower($slug) === 'geoventure');

        // Hôtes réservés au site principal (Geoventure) : un élément sans instance_slug qui
        // pointe vers le site principal ne doit jamais fuiter sur Pokéland ou Elandor.
        $primaryHosts = $this->primarySiteHosts();

        $query = OptionsLauncherContent::where('active', true)
            ->orderBy('sort_order')
            ->orderByDesc('created_at');

        if ($slug !== null) {
            $query->where(function ($q) use ($slug) {
                $q->where('instance_slug', $slug)
                    ->orWhereNull('instance_slug')
                    ->orWhere('instance_slug', '');
            });
        }

        $items = $query->get()->filter(function ($item) use ($slug, $isDefaultInstance, $primaryHosts) {
            if ($slug === null || $isDefaultInstance) {
                return true;
            }
            if (!empty($item->instance_slug)) {
                return strtolower((string) $item->instance_slug) === strtolower($slug);
            }
            // Élément global (instance_slug vide) sur une instance secondaire :
            // on exclut automatiquement les liens pointant vers le site principal (geoventure.fr, map.geoventure.fr…).
            $itemHost = OptionsServer::hostOf($item->url);
            if ($itemHost !== '' && $this->matchesPrimaryHost($itemHost, $primaryHosts)) {
                return false;
            }
            return true;
        });

        $map = fn ($item) => [
            'id'           => $item->id,
            'instanceSlug' => $item->instance_slug ?: null,
            'title'        => $item->title,
            'description'  => $item->description,
            'icon'         => $item->icon,
            'imageUrl'     => $item->image_url,
            'url'          => $item->url,
            'sortOrder'    => $item->sort_order,
            'createdAt'    => $item->created_at?->toIso8601String(),
        ];

        $grouped = [
            'news_banners' => $items->where('section', 'news_banner')->values()->map($map),
            'shortcuts'    => $items->where('section', 'shortcut')->values()->map($map),
            'discover'     => $items->where('section', 'discover')->values()->map($map),
        ];

        return response()->json($grouped, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    private function primarySiteHosts(): array
    {
        $hosts = ['geoventure.fr'];
        $general = OptionsGeneral::first();
        if ($general?->azuriom_url) {
            $hosts[] = OptionsServer::hostOf($general->azuriom_url);
        }
        if ($general?->map_url) {
            $hosts[] = OptionsServer::hostOf($general->map_url);
        }
        $primaryAz = OptionsAzuriom::where('is_primary', true)->first();
        if ($primaryAz?->url) {
            $hosts[] = OptionsServer::hostOf($primaryAz->url);
        }
        $defaultSrv = OptionsServer::where('is_default', true)->first();
        if ($defaultSrv) {
            foreach ([$defaultSrv->site_url, $defaultSrv->azauth_url, $defaultSrv->map_url] as $u) {
                if ($u) {
                    $hosts[] = OptionsServer::hostOf($u);
                }
            }
        }
        return array_values(array_unique(array_filter($hosts)));
    }

    private function matchesPrimaryHost(string $host, array $primaryHosts): bool
    {
        foreach ($primaryHosts as $base) {
            if ($host === $base || str_ends_with($host, '.' . $base)) {
                return true;
            }
        }
        return false;
    }
}

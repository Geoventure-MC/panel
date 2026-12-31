<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\OptionsNotification;
use App\Models\OptionsServer;
use Illuminate\Support\Carbon;

class NotificationController extends Controller
{
    public function getNotifications()
    {
        $rawInstance = trim((string) request()->query('instance', ''));
        $instance = $rawInstance !== '' ? OptionsServer::resolveInstance($rawInstance) : null;
        $slug = $instance
            ? ($instance->instance_slug ?: (string) $instance->server_id)
            : ($rawInstance !== '' ? strtolower($rawInstance) : null);

        $query = OptionsNotification::where('active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', Carbon::now());
            });

        if ($slug !== null) {
            $query->where(function ($q) use ($slug) {
                $q->whereNull('instance_slug')
                    ->orWhere('instance_slug', '')
                    ->orWhere('instance_slug', $slug);
            });
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($n) => [
                'id'           => $n->id,
                'type'         => $n->type,
                'instanceSlug' => $n->instance_slug ?: null,
                'message'      => $n->message,
                'url'          => $n->url,
                'expiresAt'    => $n->expires_at?->toIso8601String(),
                'createdAt'    => $n->created_at->toIso8601String(),
            ]);

        return response()->json($notifications, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}

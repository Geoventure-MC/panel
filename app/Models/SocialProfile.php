<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SocialProfile extends Model
{
    public const ONLINE_TTL_SECONDS = 100;

    protected $table = 'social_profiles';

    protected $fillable = [
        'account_key',
        'site_host',
        'azuriom_user_id',
        'username',
        'username_lower',
        'skin_url',
        'presence_mode',
        'activity_state',
        'current_instance',
        'current_channel',
        'custom_status',
        'last_seen_at',
    ];

    protected $casts = [
        'azuriom_user_id' => 'integer',
        'last_seen_at'    => 'datetime',
    ];

    /**
     * Statut public visible par les amis (respecte le mode Invisible et l'expiration de présence).
     */
    public function publicStatus(?Carbon $now = null): string
    {
        $now = $now ?? Carbon::now();
        if ($this->presence_mode === 'invisible') {
            return 'offline';
        }
        if (!$this->last_seen_at || $this->last_seen_at->lt($now->copy()->subSeconds(self::ONLINE_TTL_SECONDS))) {
            return 'offline';
        }
        if ($this->activity_state === 'in_game') {
            return 'in_game';
        }
        if ($this->presence_mode === 'dnd') {
            return 'dnd';
        }
        return 'online';
    }

    /** Ce qu'un inconnu peut voir : qui c'est, jamais où il est ni s'il est connecté. */
    public function toCardArray(): array
    {
        return [
            'id'        => $this->id,
            'site_host' => $this->site_host,
            'username'  => $this->username,
            'skin_url'  => $this->skin_url,
        ];
    }

    /** Présence comprise : réservé aux amis acceptés et aux membres du même groupe. */
    public function toPublicArray(bool $isSelf = false): array
    {
        $status = $isSelf
            ? ($this->activity_state === 'in_game' ? 'in_game' : ($this->presence_mode ?: 'online'))
            : $this->publicStatus();

        $visible = $isSelf || $status !== 'offline';

        return [
            'id'               => $this->id,
            'site_host'        => $this->site_host,
            'username'         => $this->username,
            'skin_url'         => $this->skin_url,
            'status'           => $status,
            'presence_mode'    => $isSelf ? ($this->presence_mode ?: 'online') : null,
            'activity_state'   => $visible ? ($this->activity_state ?: 'launcher') : 'offline',
            'current_instance' => $visible ? $this->current_instance : null,
            'current_channel'  => $visible ? ($this->current_channel ?: 'stable') : null,
            'custom_status'    => $visible ? $this->custom_status : null,
            'last_seen_at'     => $visible && $this->last_seen_at ? $this->last_seen_at->toIso8601String() : null,
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialFriendship extends Model
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_BLOCKED  = 'blocked';
    /** Refusée par le destinataire, ou annulée par le demandeur : gardée pour espacer les nouvelles demandes. */
    public const STATUS_DECLINED  = 'declined';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'social_friendships';

    protected $fillable = [
        'requester_id',
        'addressee_id',
        'status',
        'pair_key',
    ];

    /** Clé commune aux deux sens d'une relation. Vide pour un blocage : chacun peut bloquer l'autre. */
    public static function pairKey(int $a, int $b): string
    {
        return min($a, $b) . ':' . max($a, $b);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'requester_id');
    }

    public function addressee(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'addressee_id');
    }
}

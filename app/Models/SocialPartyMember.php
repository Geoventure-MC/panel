<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPartyMember extends Model
{
    public const STATUS_INVITED = 'invited';
    public const STATUS_JOINED  = 'joined';
    public const STATUS_KICKED  = 'kicked';

    protected $table = 'social_party_members';

    protected $fillable = [
        'party_id',
        'profile_id',
        'status',
        'joined_at',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(SocialParty::class, 'party_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'profile_id');
    }
}

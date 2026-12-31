<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialParty extends Model
{
    protected $table = 'social_parties';

    protected $fillable = [
        'code',
        'name',
        'leader_id',
        'instance_slug',
        'channel',
        'max_members',
        'launch_nonce',
        'launch_requested_at',
    ];

    protected $casts = [
        'max_members'         => 'integer',
        'launch_requested_at' => 'datetime',
    ];

    public function leader(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'leader_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(SocialPartyMember::class, 'party_id');
    }
}

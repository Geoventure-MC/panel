<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialMessage extends Model
{
    public const CHANNEL_DM    = 'dm';
    public const CHANNEL_PARTY = 'party';

    protected $table = 'social_messages';

    protected $fillable = [
        'channel_type',
        'party_id',
        'sender_id',
        'recipient_id',
        'body',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(SocialProfile::class, 'recipient_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(SocialParty::class, 'party_id');
    }
}

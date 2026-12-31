<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Message signalé par un joueur : copie gardée pour l'équipe, même après l'effacement du message. */
class SocialReport extends Model
{
    public const STATUS_OPEN   = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $table = 'social_reports';

    protected $fillable = [
        'reporter_id',
        'target_id',
        'message_id',
        'reporter_name',
        'target_name',
        'body',
        'status',
    ];
}

<?php

namespace App\Console\Commands;

use App\Models\SocialFriendship;
use App\Models\SocialMessage;
use App\Models\SocialParty;
use App\Models\SocialReport;
use Illuminate\Console\Command;

class PurgeSocialCommand extends Command
{
    public const KEEP_DAYS = 30;

    protected $signature = 'social:purge';

    protected $description = 'Efface les messages du launcher de plus de 30 jours et les groupes abandonnés';

    public function handle(): int
    {
        $limit = now()->subDays(self::KEEP_DAYS);

        $messages = SocialMessage::where('created_at', '<', $limit)->delete();
        $parties = SocialParty::where('updated_at', '<', $limit)
            ->whereDoesntHave('members', fn ($q) => $q->whereHas('profile', fn ($p) => $p->where('last_seen_at', '>=', $limit)))
            ->delete();
        SocialFriendship::whereIn('status', [SocialFriendship::STATUS_DECLINED, SocialFriendship::STATUS_CANCELLED])
            ->where('updated_at', '<', $limit)->delete();
        SocialReport::where('status', SocialReport::STATUS_CLOSED)->where('updated_at', '<', $limit)->delete();

        $this->info("{$messages} message(s) et {$parties} groupe(s) effacés.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OptionsGeneral;
use App\Models\SocialMessage;
use App\Models\SocialParty;
use App\Models\SocialProfile;
use App\Models\SocialReport;

/** Amis et groupes du launcher : interrupteur général et messages signalés par les joueurs. */
class SocialController extends Controller
{
    public function index()
    {
        return view('admin.social', [
            'enabled' => (bool) (OptionsGeneral::first()?->social_enabled ?? true),
            'reports' => SocialReport::orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SocialReport::STATUS_OPEN])->orderByDesc('id')->paginate(30),
            'counts'  => [
                'profiles' => SocialProfile::count(),
                'online'   => SocialProfile::where('last_seen_at', '>=', now()->subSeconds(SocialProfile::ONLINE_TTL_SECONDS))->count(),
                'parties'  => SocialParty::count(),
                'open'     => SocialReport::where('status', SocialReport::STATUS_OPEN)->count(),
            ],
        ]);
    }

    public function toggle()
    {
        $general = OptionsGeneral::firstOrFail();
        $general->update(['social_enabled' => !$general->social_enabled]);
        AuditLog::record('social.toggle', $general, ['social_enabled' => $general->social_enabled]);

        return redirect()->route('admin.social')->with('success', __($general->social_enabled ? 'social.enabled_ok' : 'social.disabled_ok'));
    }

    /** Clôt un signalement ; avec « effacer », retire aussi le message du launcher. */
    public function close(SocialReport $report)
    {
        $erase = request()->boolean('erase');
        if ($erase) {
            SocialMessage::where('id', $report->message_id)->delete();
        }
        $report->update(['status' => SocialReport::STATUS_CLOSED]);
        AuditLog::record($erase ? 'social.report.erase' : 'social.report.close', $report);

        return redirect()->route('admin.social')->with('success', __($erase ? 'social.erased_ok' : 'social.closed_ok'));
    }
}

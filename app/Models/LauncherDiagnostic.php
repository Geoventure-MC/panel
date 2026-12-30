<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LauncherDiagnostic extends Model
{
    protected $table = 'launcher_diagnostics';

    protected $fillable = ['short_id', 'launcher_version', 'instance', 'os', 'summary', 'report', 'ip_hash', 'handled'];

    protected $casts = ['handled' => 'boolean'];

    /** Rapports gardés 30 jours. */
    public const KEEP_DAYS = 30;

    /** Identifiant court affiché au joueur par le launcher. */
    public const SHORT_ID = '/^GV-[A-Z0-9]{4}-[A-Z0-9]{4}\z/';
}

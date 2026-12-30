<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('launcher_diagnostics', 'short_id')) {
            return;
        }
        // Identifiant « GV-XXXX-XXXX » envoyé par le launcher (absent des anciens).
        Schema::table('launcher_diagnostics', function (Blueprint $table) {
            $table->string('short_id', 12)->nullable()->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('launcher_diagnostics', 'short_id')) {
            return;
        }
        Schema::table('launcher_diagnostics', function (Blueprint $table) {
            $table->dropIndex(['short_id']);
            $table->dropColumn('short_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Version de Minecraft et loader propres au canal Test (vide = ceux du canal Stable). */
return new class extends Migration
{
    private const COLUMNS = ['test_minecraft_version' => 32, 'test_loader_type' => 32, 'test_loader_build_version' => 64];

    public function up(): void
    {
        Schema::table('options_server', function (Blueprint $table) {
            foreach (self::COLUMNS as $name => $length) {
                if (!Schema::hasColumn('options_server', $name)) {
                    $table->string($name, $length)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        $cols = array_filter(array_keys(self::COLUMNS), fn ($c) => Schema::hasColumn('options_server', $c));
        if ($cols) {
            Schema::table('options_server', fn (Blueprint $table) => $table->dropColumn($cols));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ui_layouts')) {
            return;
        }
        Schema::create('ui_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('cible', 10)->index(); // brouillon, test, stable
            $table->json('data')->nullable();     // vide = apparence d'origine
            $table->foreignId('user_id')->nullable();
            $table->string('note', 120)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ui_layouts');
    }
};

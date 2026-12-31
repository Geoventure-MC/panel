<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('options_server')) {
            Schema::table('options_server', function (Blueprint $table) {
                if (!Schema::hasColumn('options_server', 'site_url')) {
                    $table->string('site_url', 255)->nullable()->after('theme_color');
                }
                if (!Schema::hasColumn('options_server', 'azauth_url')) {
                    $table->string('azauth_url', 255)->nullable()->after('site_url');
                }
                if (!Schema::hasColumn('options_server', 'news_url')) {
                    $table->string('news_url', 255)->nullable()->after('azauth_url');
                }
                if (!Schema::hasColumn('options_server', 'map_url')) {
                    $table->string('map_url', 255)->nullable()->after('news_url');
                }
                if (!Schema::hasColumn('options_server', 'discord_url')) {
                    $table->string('discord_url', 255)->nullable()->after('map_url');
                }
                if (!Schema::hasColumn('options_server', 'description')) {
                    $table->string('description', 255)->nullable()->after('discord_url');
                }
                if (!Schema::hasColumn('options_server', 'allow_fallback_account')) {
                    $table->boolean('allow_fallback_account')->default(true)->after('description');
                }
                if (!Schema::hasColumn('options_server', 'geoventure_features')) {
                    $table->boolean('geoventure_features')->nullable()->after('allow_fallback_account');
                }
            });
        }

        if (Schema::hasTable('options_launcher_content')) {
            Schema::table('options_launcher_content', function (Blueprint $table) {
                if (!Schema::hasColumn('options_launcher_content', 'instance_slug')) {
                    $table->string('instance_slug', 64)->nullable()->index()->after('section');
                }
            });
        }

        if (Schema::hasTable('options_notifications')) {
            Schema::table('options_notifications', function (Blueprint $table) {
                if (!Schema::hasColumn('options_notifications', 'instance_slug')) {
                    $table->string('instance_slug', 64)->nullable()->index()->after('type');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('options_server')) {
            Schema::table('options_server', function (Blueprint $table) {
                $cols = array_filter(
                    ['site_url', 'azauth_url', 'news_url', 'map_url', 'discord_url', 'description', 'allow_fallback_account', 'geoventure_features'],
                    fn ($c) => Schema::hasColumn('options_server', $c)
                );
                if ($cols) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('options_launcher_content') && Schema::hasColumn('options_launcher_content', 'instance_slug')) {
            Schema::table('options_launcher_content', function (Blueprint $table) {
                $table->dropColumn('instance_slug');
            });
        }

        if (Schema::hasTable('options_notifications') && Schema::hasColumn('options_notifications', 'instance_slug')) {
            Schema::table('options_notifications', function (Blueprint $table) {
                $table->dropColumn('instance_slug');
            });
        }
    }
};

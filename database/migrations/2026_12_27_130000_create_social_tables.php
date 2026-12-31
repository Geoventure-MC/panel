<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('social_profiles')) {
            Schema::create('social_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('account_key', 191)->unique();
                $table->string('site_host', 128)->index();
                $table->unsignedBigInteger('azuriom_user_id')->default(0);
                $table->string('username', 64);
                $table->string('username_lower', 64)->index();
                $table->string('skin_url', 512)->nullable();
                $table->string('presence_mode', 16)->default('online');
                $table->string('activity_state', 16)->default('offline');
                $table->string('current_instance', 64)->nullable();
                $table->string('current_channel', 16)->nullable();
                $table->string('custom_status', 120)->nullable();
                $table->timestamp('last_seen_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('social_friendships')) {
            Schema::create('social_friendships', function (Blueprint $table) {
                $table->id();
                $table->foreignId('requester_id')->constrained('social_profiles')->cascadeOnDelete();
                $table->foreignId('addressee_id')->constrained('social_profiles')->cascadeOnDelete();
                $table->string('status', 16)->default('pending')->index();
                $table->string('pair_key', 48)->nullable()->unique();
                $table->timestamps();

                $table->unique(['requester_id', 'addressee_id']);
                $table->index(['addressee_id', 'status']);
            });
        }

        if (!Schema::hasTable('social_parties')) {
            Schema::create('social_parties', function (Blueprint $table) {
                $table->id();
                $table->string('code', 16)->unique();
                $table->string('name', 64);
                $table->foreignId('leader_id')->constrained('social_profiles')->cascadeOnDelete();
                $table->string('instance_slug', 64)->default('geoventure');
                $table->string('channel', 16)->default('stable');
                $table->unsignedTinyInteger('max_members')->default(8);
                $table->string('launch_nonce', 32)->nullable();
                $table->timestamp('launch_requested_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('social_party_members')) {
            Schema::create('social_party_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('party_id')->constrained('social_parties')->cascadeOnDelete();
                $table->foreignId('profile_id')->constrained('social_profiles')->cascadeOnDelete();
                $table->string('status', 16)->default('invited')->index();
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();

                $table->unique(['party_id', 'profile_id']);
                $table->index(['profile_id', 'status']);
            });
        }

        if (!Schema::hasTable('social_messages')) {
            Schema::create('social_messages', function (Blueprint $table) {
                $table->id();
                $table->string('channel_type', 16)->index();
                $table->foreignId('party_id')->nullable()->constrained('social_parties')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('social_profiles')->cascadeOnDelete();
                $table->foreignId('recipient_id')->nullable()->constrained('social_profiles')->cascadeOnDelete();
                $table->string('body', 500);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index('created_at');
                $table->index(['channel_type', 'party_id', 'id']);
                $table->index(['channel_type', 'sender_id', 'recipient_id', 'id'], 'social_msg_dm_idx');
                $table->index(['channel_type', 'recipient_id', 'read_at'], 'social_msg_unread_idx');
            });
        }

        if (!Schema::hasTable('social_reports')) {
            Schema::create('social_reports', function (Blueprint $table) {
                $table->id();
                // Sans clé étrangère : le signalement survit à l'effacement du message.
                $table->unsignedBigInteger('reporter_id');
                $table->unsignedBigInteger('target_id')->index();
                $table->unsignedBigInteger('message_id');
                $table->string('reporter_name', 64);
                $table->string('target_name', 64);
                $table->string('body', 500);
                $table->string('status', 16)->default('open')->index();
                $table->timestamps();

                $table->unique(['reporter_id', 'message_id']);
            });
        }

        if (Schema::hasTable('options_general') && !Schema::hasColumn('options_general', 'social_enabled')) {
            Schema::table('options_general', function (Blueprint $table) {
                $table->boolean('social_enabled')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('options_general', 'social_enabled')) {
            Schema::table('options_general', fn (Blueprint $table) => $table->dropColumn('social_enabled'));
        }
        Schema::dropIfExists('social_reports');
        Schema::dropIfExists('social_messages');
        Schema::dropIfExists('social_party_members');
        Schema::dropIfExists('social_parties');
        Schema::dropIfExists('social_friendships');
        Schema::dropIfExists('social_profiles');
    }
};

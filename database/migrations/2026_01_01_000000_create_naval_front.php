<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->boolean('guest');
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('player_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->unsignedTinyInteger('avatar');
        });

        Schema::create('user_settings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('preferences');
        });

        Schema::create('player_statistics', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            foreach (['xp', 'wins', 'losses', 'streak', 'hits', 'attempts'] as $key) {
                $table->unsignedInteger($key)->default(0);
            }
        });

        Schema::create('rankings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('elo')->default(1000)->index();
            $table->unsignedInteger('wins')->default(0);
            $table->unsignedInteger('losses')->default(0);
        });

        Schema::create('achievements', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->string('name_vi');
            $table->string('name_en');
        });

        Schema::create('user_achievements', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('achievement_id', 32);
            $table->foreign('achievement_id')->references('id')->on('achievements');
            $table->timestamp('earned_at')->useCurrent();
            $table->primary(['user_id', 'achievement_id']);
        });

        // Game IDs are zero-based array positions, never AUTO_INCREMENT values.
        Schema::create('commanders', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name');
            $table->unsignedTinyInteger('cost');
            $table->unsignedTinyInteger('cooldown');
            $table->unsignedTinyInteger('max_uses');
        });

        Schema::create('ships', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name_vi');
            $table->string('name_en');
            $table->unsignedTinyInteger('length');
        });

        Schema::create('maps', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name');
            $table->json('blocked');
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('phase', 20)->index();
            $table->json('state');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('code', 6);
            $table->string('mode', 12);
            $table->unsignedTinyInteger('capacity');
            $table->unsignedTinyInteger('map_id');
            $table->foreign('map_id')->references('id')->on('maps');
            $table->boolean('ranked');
            $table->string('phase', 20);
            $table->unsignedInteger('started_at');
            $table->unsignedInteger('ended_at')->nullable();
            $table->unsignedInteger('logged')->default(0);
        });

        Schema::create('match_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('name', 20);
            $table->unsignedTinyInteger('commander_id');
            $table->foreign('commander_id')->references('id')->on('commanders');
            $table->unsignedTinyInteger('rank')->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('attempts')->default(0);
            $table->smallInteger('elo_delta')->default(0);
            $table->unsignedSmallInteger('xp')->default(0);
            $table->unique(['match_id', 'user_id']);
            $table->index(['user_id', 'match_id']);
        });

        Schema::create('ship_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_player_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('ship_id');
            $table->foreign('ship_id')->references('id')->on('ships');
            $table->unsignedTinyInteger('cell');
            $table->boolean('vertical');
            $table->unique(['match_player_id', 'ship_id']);
        });

        Schema::create('match_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->foreignId('user_id')->constrained();
            $table->json('event');
            $table->unique(['match_id', 'sequence']);
        });
    }

    public function down(): void
    {
        foreach ([
            'match_actions', 'ship_placements', 'match_players', 'matches', 'rooms',
            'maps', 'ships', 'commanders', 'user_achievements', 'achievements',
            'rankings', 'player_statistics', 'user_settings', 'player_profiles', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

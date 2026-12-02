<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['match_sheet_players', 'match_sheets'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "Cannot drop {$table}: it contains data. Back up or migrate those records before removing the legacy tables."
                );
            }
        }

        Schema::dropIfExists('match_sheet_players');
        Schema::dropIfExists('match_sheets');
    }

    public function down(): void
    {
        if (! Schema::hasTable('match_sheets')) {
            Schema::create('match_sheets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
                $table->dateTime('match_date');
                $table->integer('local_score')->default(0);
                $table->integer('visitor_score')->default(0);
                $table->text('incidents')->nullable();
                $table->string('status', 50)->default('completed');
                $table->bigInteger('referee1');
                $table->bigInteger('referee2')->nullable();
                $table->bigInteger('referee3')->nullable();
                $table->bigInteger('referee4')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('match_sheet_players')) {
            Schema::create('match_sheet_players', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('match_sheet_id')->constrained('match_sheets')->cascadeOnDelete();
                $table->foreignId('player_id')->constrained('players')->restrictOnDelete();
                $table->boolean('is_starter')->default(1);
                $table->integer('goals')->default(0);
                $table->integer('yellow_cards')->default(0);
                $table->integer('red_cards')->default(0);
                $table->timestamps();
            });
        }
    }
};

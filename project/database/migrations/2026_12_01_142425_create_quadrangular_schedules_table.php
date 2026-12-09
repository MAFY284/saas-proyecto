<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quadrangular_schedules', function (Blueprint $table) {
        $table->id();

        $table->foreignId('tournament_id')
            ->unique()
            ->constrained('tournaments')
            ->cascadeOnDelete();

        $table->time('semifinal_1_time');
        $table->time('semifinal_2_time');
        $table->time('final_time');

        $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quadrangular_schedules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table): void {
            $table->unsignedBigInteger('local_team_id')->nullable()->change();
            $table->unsignedBigInteger('visitor_team_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $hasPendingTeams = DB::table('matches')
            ->whereNull('local_team_id')
            ->orWhereNull('visitor_team_id')
            ->exists();

        if ($hasPendingTeams) {
            throw new RuntimeException(
                'Asigna los equipos pendientes antes de revertir esta migración.'
            );
        }

        Schema::table('matches', function (Blueprint $table): void {
            $table->unsignedBigInteger('local_team_id')->nullable(false)->change();
            $table->unsignedBigInteger('visitor_team_id')->nullable(false)->change();
        });
    }
};
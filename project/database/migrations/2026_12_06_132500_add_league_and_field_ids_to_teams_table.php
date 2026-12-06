<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->foreignId('league_id')
                ->nullable()
                ->constrained('leagues')
                ->nullOnDelete();
            $table->foreignId('field_id')
                ->nullable()
                ->constrained('fields')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->dropForeign(['league_id']);
            $table->dropForeign(['field_id']);
            $table->dropColumn(['league_id', 'field_id']);
        });
    }
};

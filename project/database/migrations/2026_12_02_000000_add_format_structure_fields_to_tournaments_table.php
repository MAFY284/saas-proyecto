<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->unsignedSmallInteger('teams_count')->nullable()->after('format');
            $table->unsignedSmallInteger('groups_count')->nullable()->after('teams_count');
            $table->unsignedSmallInteger('qualifiers_per_group')->nullable()->after('groups_count');
            $table->unsignedSmallInteger('rounds_count')->nullable()->after('qualifiers_per_group');
            $table->boolean('has_return_leg')->default(false)->after('rounds_count');
        });

        $legacyFormats = [
            'Liga' => 'league',
            'Eliminatoria' => 'knockout',
            'Eliminación directa' => 'knockout',
            'Copa' => 'cup',
            'Fase de grupos' => 'group_stage',
            'Grupos' => 'group_stage',
            'Mixto' => 'mixed',
            'Triangular' => 'triangular',
            'Cuadrangular' => 'quadrangular',
            'Hexagonal' => 'hexagonal',
            'Amistoso' => 'friendly',
        ];

        foreach ($legacyFormats as $legacy => $format) {
            DB::table('tournaments')
                ->where('format', $legacy)
                ->update(['format' => $format]);
        }

        $allowedFormats = [
            'league',
            'knockout',
            'cup',
            'group_stage',
            'mixed',
            'triangular',
            'quadrangular',
            'hexagonal',
            'friendly',
            'other',
        ];

        DB::table('tournaments')
            ->whereNull('format')
            ->orWhereNotIn('format', $allowedFormats)
            ->update(['format' => 'other']);
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn([
                'teams_count',
                'groups_count',
                'qualifiers_per_group',
                'rounds_count',
                'has_return_leg',
            ]);
        });
    }
};

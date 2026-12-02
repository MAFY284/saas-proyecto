<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MATCHES_INDEX = 'matches_matchday_id_fk_support_index';

    public function up(): void
    {
        if (! Schema::hasTable('matches') || ! Schema::hasTable('matchdays')) {
            throw new RuntimeException('Cannot restore matchday compatibility: matches and matchdays tables must exist.');
        }

        $foreignKey = null;

        if (Schema::hasColumn('matches', 'matchday_id')) {
            foreach (Schema::getForeignKeys('matches') as $candidate) {
                if ($candidate['columns'] === ['matchday_id']) {
                    $foreignKey = $candidate;
                    break;
                }
            }

            if (
                $foreignKey !== null
                && (
                    $foreignKey['foreign_table'] !== 'matchdays'
                    || $foreignKey['foreign_columns'] !== ['id']
                )
            ) {
                throw new RuntimeException('Cannot restore matchday compatibility: matches.matchday_id references an unexpected table.');
            }

            if ($foreignKey === null) {
                $hasOrphanedMatches = DB::table('matches as matches')
                    ->leftJoin('matchdays', 'matches.matchday_id', '=', 'matchdays.id')
                    ->whereNotNull('matches.matchday_id')
                    ->whereNull('matchdays.id')
                    ->exists();

                if ($hasOrphanedMatches) {
                    throw new RuntimeException('Cannot add the matchday_id foreign key: existing matches reference missing matchdays.');
                }
            }
        }

        if (! Schema::hasColumn('matches', 'matchday')) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->integer('matchday')->nullable()->after('visitor_goals');
            });
        }

        if (! Schema::hasColumn('matches', 'matchday_id')) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->foreignId('matchday_id')
                    ->nullable()
                    ->after('tournament_id')
                    ->constrained('matchdays')
                    ->cascadeOnDelete();
            });
        } else {
            $matchdayColumn = collect(Schema::getColumns('matches'))
                ->firstWhere('name', 'matchday_id');

            if (! $matchdayColumn['nullable']) {
                if ($foreignKey !== null) {
                    Schema::table('matches', function (Blueprint $table): void {
                        $table->dropForeign(['matchday_id']);
                    });

                    $foreignKey = null;
                }

                Schema::table('matches', function (Blueprint $table): void {
                    $table->unsignedBigInteger('matchday_id')->nullable()->change();
                });
            }

            if ($foreignKey === null) {
                Schema::table('matches', function (Blueprint $table): void {
                    $table->foreign('matchday_id')
                        ->references('id')
                        ->on('matchdays')
                        ->cascadeOnDelete();
                });
            }
        }

        if (! Schema::hasIndex('matches', self::MATCHES_INDEX)) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->index('matchday_id', self::MATCHES_INDEX);
            });
        }
    }

    public function down(): void
    {
        // Keep the legacy CRUD-compatible schema until the application switches to matchday_id.
    }
};

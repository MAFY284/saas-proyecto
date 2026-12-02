<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertUniqueIndexesCanBeAdded();
        $this->assertMatchdayReferencesAreValid();

        if (! Schema::hasTable('eliminations')) {
            Schema::create('eliminations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tournament_id')
                    ->constrained('tournaments')
                    ->cascadeOnDelete();
                $table->string('name', 100);
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->unsignedSmallInteger('order')->default(1);
                $table->string('status', 30)->default('scheduled');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('eliminations', ['tournament_id', 'name'], 'unique')) {
            Schema::table('eliminations', function (Blueprint $table): void {
                $table->unique(['tournament_id', 'name'], 'eliminations_tournament_name_unique');
            });
        }

        if (! Schema::hasTable('matchdays')) {
            Schema::create('matchdays', function (Blueprint $table) {
                $table->id();
                $table->foreignId('elimination_id')
                    ->constrained('eliminations')
                    ->cascadeOnDelete();
                $table->string('name', 100);
                $table->date('date');
                $table->unsignedSmallInteger('order')->default(1);
                $table->string('status', 30)->default('scheduled');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('matchdays', ['elimination_id', 'name'], 'unique')) {
            Schema::table('matchdays', function (Blueprint $table): void {
                $table->unique(['elimination_id', 'name'], 'matchdays_elimination_name_unique');
            });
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
        } elseif (! Schema::hasForeignKey('matches', ['matchday_id'])) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->foreign('matchday_id')
                    ->references('id')
                    ->on('matchdays')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasIndex('matches', ['matchday_id', 'local_team_id', 'visitor_team_id'], 'unique')) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->unique(
                    ['matchday_id', 'local_team_id', 'visitor_team_id'],
                    'matches_matchday_teams_unique'
                );
            });
        }

        if (! Schema::hasIndex('tournament_teams', ['tournament_id', 'team_id'], 'unique')) {
            Schema::table('tournament_teams', function (Blueprint $table): void {
                $table->unique(['tournament_id', 'team_id'], 'tournament_teams_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('tournament_teams', 'tournament_teams_unique')) {
            Schema::table('tournament_teams', function (Blueprint $table): void {
                $table->dropUnique('tournament_teams_unique');
            });
        }

        if (Schema::hasTable('matches')) {
            if (Schema::hasIndex('matches', 'matches_matchday_teams_unique')) {
                Schema::table('matches', function (Blueprint $table): void {
                    $table->dropUnique('matches_matchday_teams_unique');
                });
            }

            if (Schema::hasForeignKey('matches', ['matchday_id'])) {
                Schema::table('matches', function (Blueprint $table): void {
                    $table->dropForeign(['matchday_id']);
                });
            }

            if (Schema::hasIndex('matches', 'matches_matchday_id_fk_support_index')) {
                Schema::table('matches', function (Blueprint $table): void {
                    $table->dropIndex('matches_matchday_id_fk_support_index');
                });
            }

            if (Schema::hasColumn('matches', 'matchday_id')) {
                Schema::table('matches', function (Blueprint $table): void {
                    $table->dropColumn('matchday_id');
                });
            }
        }

        Schema::dropIfExists('matchdays');
        Schema::dropIfExists('eliminations');
    }

    private function assertUniqueIndexesCanBeAdded(): void
    {
        foreach ([
            ['eliminations', ['tournament_id', 'name'], []],
            ['matchdays', ['elimination_id', 'name'], []],
            ['matches', ['matchday_id', 'local_team_id', 'visitor_team_id'], ['matchday_id']],
            ['tournament_teams', ['tournament_id', 'team_id'], []],
        ] as [$table, $columns, $nonNullColumns]) {
            if (
                ! Schema::hasTable($table)
                || ! Schema::hasColumns($table, $columns)
                || Schema::hasIndex($table, $columns, 'unique')
            ) {
                continue;
            }

            $duplicates = DB::table($table)
                ->select($columns)
                ->groupBy($columns)
                ->havingRaw('COUNT(*) > 1');

            foreach ($nonNullColumns as $column) {
                $duplicates->whereNotNull($column);
            }

            if ($duplicates->first() !== null) {
                throw new RuntimeException(
                    "Cannot add the unique index to {$table}: existing duplicate rows must be resolved first."
                );
            }
        }
    }

    private function assertMatchdayReferencesAreValid(): void
    {
        if (! Schema::hasTable('matches') || ! Schema::hasColumn('matches', 'matchday_id')) {
            return;
        }

        foreach (Schema::getForeignKeys('matches') as $foreignKey) {
            if ($foreignKey['columns'] === ['matchday_id']) {
                if ($foreignKey['foreign_table'] !== 'matchdays') {
                    throw new RuntimeException('matches.matchday_id already references a table other than matchdays.');
                }

                return;
            }
        }

        if (! Schema::hasTable('matchdays')) {
            if (DB::table('matches')->whereNotNull('matchday_id')->exists()) {
                throw new RuntimeException('Cannot add the matchday_id foreign key: matchdays does not exist and matches contain references.');
            }

            return;
        }

        $hasOrphanedMatches = DB::table('matches as matches')
            ->leftJoin('matchdays', 'matches.matchday_id', '=', 'matchdays.id')
            ->whereNotNull('matches.matchday_id')
            ->whereNull('matchdays.id')
            ->exists();

        if ($hasOrphanedMatches) {
            throw new RuntimeException('Cannot add the matchday_id foreign key: existing matches reference missing matchdays.');
        }
    }
};
<?php

namespace Tests\Feature;

use App\Models\Elimination;
use App\Models\Field;
use App\Models\Game;
use App\Models\League;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CopaOroManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_crear_una_copa_personalizada_y_generar_grupos_y_fases(): void
    {
        $user = User::factory()->create();
        [$league, $field, $teams] = $this->makeContext(4);

        $this->actingAs($user)
            ->post(route('tournaments-pro.store'), [
                'league_id' => $league->id,
                'name' => 'Copa de Oro de Prueba',
                'format' => 'COPA_PERSONALIZADA',
                'teams_count' => 4,
                'status' => 'active',
                'start_date' => now()->addDay()->toDateString(),
                'end_date' => now()->addDays(20)->toDateString(),
                'team_ids' => $teams->pluck('id')->all(),
            ])
            ->assertRedirect(route('tournaments-pro.index'));

        $tournament = Tournament::query()->where('name', 'Copa de Oro de Prueba')->firstOrFail();

        $this->assertSame('COPA_PERSONALIZADA', $tournament->format);
        $this->assertSame(2, $tournament->groups_count);
        $this->assertSame(2, $tournament->qualifiers_per_group);
        $this->assertSame('active', $tournament->status);

        $groupStage = Elimination::query()
            ->where('tournament_id', $tournament->id)
            ->where('name', 'Fase de Grupos')
            ->firstOrFail();

        $this->assertSame(4, DB::table('matchdays')->where('elimination_id', $groupStage->id)->count());
        $this->assertSame(2, DB::table('matches')->where('tournament_id', $tournament->id)->count());
        $this->assertSame(2, DB::table('tournament_teams')->where('tournament_id', $tournament->id)->where('group_name', 'Grupo A')->count());
        $this->assertSame(2, DB::table('tournament_teams')->where('tournament_id', $tournament->id)->where('group_name', 'Grupo B')->count());

        $this->assertDatabaseHas('eliminations', ['tournament_id' => $tournament->id, 'name' => 'Semifinales']);
        $this->assertDatabaseHas('eliminations', ['tournament_id' => $tournament->id, 'name' => 'Gran Final']);
    }

    public function test_avanza_de_grupos_a_semifinales_final_y_campeon(): void
    {
        $user = User::factory()->create();
        [$league, $field, $teams] = $this->makeContext(4);

        $this->actingAs($user)->post(route('tournaments-pro.store'), [
            'league_id' => $league->id,
            'name' => 'Copa de Oro Campeón',
            'format' => 'COPA_PERSONALIZADA',
            'teams_count' => 4,
            'status' => 'active',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'team_ids' => $teams->pluck('id')->all(),
        ]);

        $tournament = Tournament::query()->where('name', 'Copa de Oro Campeón')->firstOrFail();

        $this->updateGamesForStage($user, $tournament, 1, 2, 0);

        $semifinals = Game::query()
            ->where('tournament_id', $tournament->id)
            ->where('matchday', 5)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $semifinals);

        $this->updateGamesForStage($user, $tournament, 2, 2, 1);

        $final = Game::query()
            ->where('tournament_id', $tournament->id)
            ->where('matchday', 6)
            ->firstOrFail();

        $this->updateGame($user, $final, 3, 0);

        $this->assertSame('finished', $tournament->fresh()->status);

        $this->actingAs($user)
            ->get(route('tournaments-pro.index'))
            ->assertOk()
            ->assertSee('Campeón del Torneo')
            ->assertSee($final->fresh()->localTeam->name);
    }

    public function test_la_copa_oficial_genera_dos_grupos_de_ocho_y_cuartos_de_final(): void
    {
        $user = User::factory()->create();
        [$league, $field, $teams] = $this->makeContext(16);

        $this->actingAs($user)->post(route('tournaments-pro.store'), [
            'league_id' => $league->id,
            'name' => 'Copa de Oro Oficial',
            'format' => 'COPA_ORO_OFICIAL',
            'teams_count' => 16,
            'status' => 'active',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'team_ids' => $teams->pluck('id')->all(),
        ]);

        $tournament = Tournament::query()->where('name', 'Copa de Oro Oficial')->firstOrFail();

        $this->assertSame(2, $tournament->groups_count);
        $this->assertSame(4, $tournament->qualifiers_per_group);
        $this->assertSame(8, DB::table('tournament_teams')->where('tournament_id', $tournament->id)->where('group_name', 'Grupo A')->count());
        $this->assertSame(8, DB::table('tournament_teams')->where('tournament_id', $tournament->id)->where('group_name', 'Grupo B')->count());
        $this->assertSame(32, DB::table('matches')->where('tournament_id', $tournament->id)->count());

        $this->assertDatabaseHas('eliminations', ['tournament_id' => $tournament->id, 'name' => 'Cuartos de Final']);
        $this->assertDatabaseHas('eliminations', ['tournament_id' => $tournament->id, 'name' => 'Semifinales']);
        $this->assertDatabaseHas('eliminations', ['tournament_id' => $tournament->id, 'name' => 'Gran Final']);
    }

    private function updateGamesForStage(User $user, Tournament $tournament, int $eliminationOrder, int $localGoals, int $visitorGoals): void
    {
        $games = Game::query()
            ->where('tournament_id', $tournament->id)
            ->whereHas('matchdayRecord.elimination', fn ($query) => $query->where('order', $eliminationOrder))
            ->orderBy('id')
            ->get();

        foreach ($games as $game) {
            $this->updateGame($user, $game, $localGoals, $visitorGoals);
        }
    }

    private function updateGame(User $user, Game $game, int $localGoals, int $visitorGoals): void
    {
        $game->loadMissing(['localTeam', 'visitorTeam', 'field']);

        $this->actingAs($user)
            ->put(route('matches.update', $game), [
                'tournament_id' => $game->tournament_id,
                'local_team_name' => $game->localTeam->name,
                'visitor_team_name' => $game->visitorTeam->name,
                'field_name' => $game->field->name,
                'date_time' => $game->date_time->format('Y-m-d\TH:i'),
                'local_goals' => $localGoals,
                'visitor_goals' => $visitorGoals,
                'matchday' => $game->matchday,
                'status' => 'finished',
                'notes' => '',
            ])
            ->assertRedirect(route('matches.index'));
    }

    /**
     * @return array{0: League, 1: Field, 2: Collection<int, Team>}
     */
    private function makeContext(int $teamCount): array
    {
        $countryId = DB::table('countries')->insertGetId([
            'name' => 'México',
            'iso2_code' => 'MX',
        ]);
        $divisionId = DB::table('admin_divisions')->insertGetId([
            'country_id' => $countryId,
            'name' => 'Jalisco',
        ]);
        $municipalityId = DB::table('municipalities')->insertGetId([
            'admin_division_id' => $divisionId,
            'name' => 'Guadalajara',
        ]);
        $localityId = DB::table('localities')->insertGetId([
            'municipality_id' => $municipalityId,
            'name' => 'Guadalajara',
        ]);
        $addressId = DB::table('addresses')->insertGetId([
            'name' => 'Cancha de prueba',
            'country_id' => $countryId,
            'admin_division_id' => $divisionId,
            'municipality_id' => $municipalityId,
            'locality_id' => $localityId,
            'line_1' => 'Calle 1',
        ]);

        $field = Field::query()->create([
            'address_id' => $addressId,
            'name' => 'Cancha Copa de Oro',
            'status' => 'available',
        ]);

        $league = League::factory()->create();

        $teams = collect(range(1, $teamCount))->map(fn (int $index) => Team::query()->create([
            'locality_id' => $localityId,
            'league_id' => $league->id,
            'field_id' => $field->id,
            'name' => 'Equipo Copa '.$index,
            'slug' => 'equipo-copa-'.$index,
            'is_active' => true,
        ]));

        return [$league, $field, $teams];
    }
}

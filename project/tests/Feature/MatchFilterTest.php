<?php

namespace Tests\Feature;

use App\Models\Elimination;
use App\Models\Game;
use App\Models\League;
use App\Models\Matchday;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MatchFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_filtros_usan_selectores_con_busqueda(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('matches.index'))
            ->assertOk()
            ->assertSee('data-searchable-name="tournament_id"', false)
            ->assertSee('data-searchable-name="elimination_id"', false)
            ->assertSee('data-searchable-name="matchday_id"', false);
    }

    public function test_filtra_partidos_por_eliminatoria(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();

        $this->actingAs($user)
            ->get(route('matches.index', ['elimination_id' => $context['cuartos']->id]))
            ->assertOk()
            ->assertSee('Equipo Cuartos Local')
            ->assertDontSee('Equipo Semifinal Local')
            ->assertDontSee('Equipo Sin Jornada Local');
    }

    public function test_filtra_partidos_por_jornada(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();

        $this->actingAs($user)
            ->get(route('matches.index', ['matchday_id' => $context['jornadaSemifinal']->id]))
            ->assertOk()
            ->assertSee('Equipo Semifinal Local')
            ->assertDontSee('Equipo Cuartos Local')
            ->assertDontSee('Equipo Sin Jornada Local');
    }

    public function test_filtra_por_torneo_eliminatoria_y_jornada_a_la_vez(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();

        $this->actingAs($user)
            ->get(route('matches.index', [
                'tournament_id' => $context['tournament']->id,
                'elimination_id' => $context['cuartos']->id,
                'matchday_id' => $context['jornadaCuartos']->id,
            ]))
            ->assertOk()
            ->assertSee('Equipo Cuartos Local')
            ->assertDontSee('Equipo Semifinal Local')
            ->assertDontSee('Equipo Sin Jornada Local');
    }

    public function test_muestra_eliminatoria_y_jornada_en_el_listado(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();

        $this->actingAs($user)
            ->get(route('matches.index', ['matchday_id' => $context['jornadaCuartos']->id]))
            ->assertOk()
            ->assertSee('Cuartos de final · Jornada 1');
    }

    public function test_el_listado_de_partidos_muestra_crear_partido_para_admin(): void
    {
        $admin = User::factory()->create([
            'email' => User::BOOTSTRAP_ADMIN_EMAIL,
        ]);

        $this->makeContext();

        $this->actingAs($admin)
            ->get(route('matches.index'))
            ->assertOk()
            ->assertSee('Crear Partido');
    }

    public function test_un_partido_programado_no_guarda_goles(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();
        $game = $context['gameCuartos'];

        $this->actingAs($user)
            ->put(route('matches.update', $game), $this->scorePayload($game, 'scheduled', 3, 2))
            ->assertRedirect(route('matches.index'));

        $game->refresh();

        $this->assertSame('scheduled', $game->status);
        $this->assertSame(0, $game->local_goals);
        $this->assertSame(0, $game->visitor_goals);
        $this->assertSame('—', $game->scoreLabel());
    }

    public function test_un_partido_finalizado_si_guarda_goles(): void
    {
        $user = User::factory()->create();
        $context = $this->makeContext();
        $game = $context['gameCuartos'];

        $this->actingAs($user)
            ->put(route('matches.update', $game), $this->scorePayload($game, 'finished', 2, 1))
            ->assertRedirect(route('matches.index'));

        $game->refresh();

        $this->assertSame('finished', $game->status);
        $this->assertSame(2, $game->local_goals);
        $this->assertSame(1, $game->visitor_goals);
        $this->assertSame('2 - 1', $game->scoreLabel());
    }

    /**
     * @return array<string, mixed>
     */
    private function scorePayload(Game $game, string $status, int $localGoals, int $visitorGoals): array
    {
        $game->loadMissing(['localTeam', 'visitorTeam', 'field']);

        return [
            'tournament_id' => $game->tournament_id,
            'local_team_name' => $game->localTeam->name,
            'visitor_team_name' => $game->visitorTeam->name,
            'field_name' => $game->field->name,
            'date_time' => $game->date_time->format('Y-m-d\TH:i'),
            'local_goals' => $localGoals,
            'visitor_goals' => $visitorGoals,
            'matchday' => $game->matchday,
            'status' => $status,
            'notes' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function makeContext(): array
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
        $fieldId = DB::table('fields')->insertGetId([
            'address_id' => $addressId,
            'name' => 'Cancha 1',
        ]);

        $teamIds = [];
        foreach ([
            'Equipo Cuartos Local',
            'Equipo Cuartos Visitante',
            'Equipo Semifinal Local',
            'Equipo Semifinal Visitante',
            'Equipo Sin Jornada Local',
            'Equipo Sin Jornada Visitante',
        ] as $index => $name) {
            $teamIds[] = DB::table('teams')->insertGetId([
                'locality_id' => $localityId,
                'name' => $name,
                'slug' => 'equipo-'.$index,
            ]);
        }

        $league = League::factory()->create();
        $tournament = Tournament::query()->create([
            'league_id' => $league->id,
            'name' => 'Copa de Prueba',
            'season' => '2026',
            'format' => 'cup',
            'status' => 'active',
        ]);

        $cuartos = Elimination::query()->create([
            'tournament_id' => $tournament->id,
            'name' => 'Cuartos de final',
            'order' => 1,
            'status' => 'scheduled',
        ]);
        $semifinal = Elimination::query()->create([
            'tournament_id' => $tournament->id,
            'name' => 'Semifinal',
            'order' => 2,
            'status' => 'scheduled',
        ]);

        $jornadaCuartos = Matchday::query()->create([
            'elimination_id' => $cuartos->id,
            'name' => 'Jornada 1',
            'date' => '2026-05-10',
            'order' => 1,
            'status' => 'scheduled',
        ]);
        $jornadaSemifinal = Matchday::query()->create([
            'elimination_id' => $semifinal->id,
            'name' => 'Jornada 1',
            'date' => '2026-05-17',
            'order' => 1,
            'status' => 'scheduled',
        ]);

        $gameCuartos = Game::query()->create([
            'tournament_id' => $tournament->id,
            'matchday_id' => $jornadaCuartos->id,
            'local_team_id' => $teamIds[0],
            'visitor_team_id' => $teamIds[1],
            'field_id' => $fieldId,
            'date_time' => '2026-05-10 18:00:00',
            'status' => 'scheduled',
        ]);
        $gameSemifinal = Game::query()->create([
            'tournament_id' => $tournament->id,
            'matchday_id' => $jornadaSemifinal->id,
            'local_team_id' => $teamIds[2],
            'visitor_team_id' => $teamIds[3],
            'field_id' => $fieldId,
            'date_time' => '2026-05-17 18:00:00',
            'status' => 'scheduled',
        ]);
        $gameSinJornada = Game::query()->create([
            'tournament_id' => $tournament->id,
            'matchday' => 5,
            'local_team_id' => $teamIds[4],
            'visitor_team_id' => $teamIds[5],
            'field_id' => $fieldId,
            'date_time' => '2026-05-24 18:00:00',
            'status' => 'scheduled',
        ]);

        return [
            'tournament' => $tournament,
            'cuartos' => $cuartos,
            'semifinal' => $semifinal,
            'jornadaCuartos' => $jornadaCuartos,
            'jornadaSemifinal' => $jornadaSemifinal,
            'gameCuartos' => $gameCuartos,
            'gameSemifinal' => $gameSemifinal,
            'gameSinJornada' => $gameSinJornada,
        ];
    }
}

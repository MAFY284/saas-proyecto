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

class MatchdayManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invitado_no_entra_al_crud_de_jornadas(): void
    {
        $this->get(route('matchdays.index'))->assertRedirect(route('login'));
        $this->get(route('matchdays.create'))->assertRedirect(route('login'));
    }

    public function test_se_puede_crear_una_jornada_con_los_campos_de_la_tabla(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();

        $this->actingAs($user)
            ->post(route('matchdays.store'), $this->payload($elimination))
            ->assertRedirect(route('matchdays.index'))
            ->assertSessionHas('status', 'Jornada creada.');

        $matchday = Matchday::query()->firstOrFail();

        $this->assertSame($elimination->id, $matchday->elimination_id);
        $this->assertSame('Jornada 1', $matchday->name);
        $this->assertSame('2026-05-10', $matchday->date->format('Y-m-d'));
        $this->assertSame(1, $matchday->order);
        $this->assertSame('scheduled', $matchday->status);
        $this->assertSame($elimination->id, $matchday->elimination->id);
        $this->assertSame($elimination->tournament_id, $matchday->elimination->tournament->id);
    }

    public function test_se_puede_actualizar_una_jornada(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        $matchday = Matchday::query()->create($this->payload($elimination));

        $this->actingAs($user)
            ->put(route('matchdays.update', $matchday), $this->payload($elimination, [
                'name' => 'Jornada 2',
                'date' => '2026-05-17',
                'order' => 2,
                'status' => 'finished',
            ]))
            ->assertRedirect(route('matchdays.index'))
            ->assertSessionHas('status', 'Jornada actualizada.');

        $matchday->refresh();

        $this->assertSame('Jornada 2', $matchday->name);
        $this->assertSame('2026-05-17', $matchday->date->format('Y-m-d'));
        $this->assertSame(2, $matchday->order);
        $this->assertSame('finished', $matchday->status);
    }

    public function test_rechaza_un_nombre_repetido_dentro_de_la_misma_eliminatoria(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        Matchday::query()->create($this->payload($elimination));

        $this->actingAs($user)
            ->from(route('matchdays.create'))
            ->post(route('matchdays.store'), $this->payload($elimination))
            ->assertRedirect(route('matchdays.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Matchday::query()->count());
    }

    public function test_permite_el_mismo_nombre_en_eliminatorias_diferentes(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        $other = $this->makeElimination('Semifinal');
        Matchday::query()->create($this->payload($elimination));

        $this->actingAs($user)
            ->post(route('matchdays.store'), $this->payload($other))
            ->assertRedirect(route('matchdays.index'));

        $this->assertSame(2, Matchday::query()->count());
    }

    public function test_rechaza_una_fecha_fuera_del_rango_de_la_eliminatoria(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();

        $this->actingAs($user)
            ->from(route('matchdays.create'))
            ->post(route('matchdays.store'), $this->payload($elimination, [
                'date' => '2026-06-15',
            ]))
            ->assertRedirect(route('matchdays.create'))
            ->assertSessionHasErrors('date');

        $this->assertSame(0, Matchday::query()->count());
    }

    public function test_no_elimina_una_jornada_con_partidos(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        $matchday = Matchday::query()->create($this->payload($elimination));
        $game = $this->makeGame($matchday, $elimination->tournament);

        $this->assertSame($matchday->id, $game->matchdayRecord->id);

        $this->actingAs($user)
            ->from(route('matchdays.index'))
            ->delete(route('matchdays.destroy-selected'), ['ids' => [$matchday->id]])
            ->assertRedirect(route('matchdays.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('matchdays', ['id' => $matchday->id]);
    }

    public function test_elimina_una_jornada_sin_partidos(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        $matchday = Matchday::query()->create($this->payload($elimination));

        $this->actingAs($user)
            ->delete(route('matchdays.destroy-selected'), ['ids' => [$matchday->id]])
            ->assertRedirect(route('matchdays.index'))
            ->assertSessionHas('status', 'Jornada eliminada.');

        $this->assertDatabaseMissing('matchdays', ['id' => $matchday->id]);
    }

    public function test_el_listado_se_puede_filtrar_por_torneo_y_eliminatoria(): void
    {
        $user = User::factory()->create();
        $elimination = $this->makeElimination();
        $other = $this->makeElimination('Semifinal');
        Matchday::query()->create($this->payload($elimination, ['name' => 'Jornada Cuartos']));
        Matchday::query()->create($this->payload($other, ['name' => 'Jornada Semifinal']));

        $this->actingAs($user)
            ->get(route('matchdays.index', [
                'tournament_id' => $elimination->tournament_id,
                'elimination_id' => $elimination->id,
            ]))
            ->assertOk()
            ->assertSee('Jornada Cuartos')
            ->assertDontSee('Jornada Semifinal');
    }

    private function makeElimination(string $name = 'Cuartos de final'): Elimination
    {
        $league = League::factory()->create();
        $tournament = Tournament::query()->create([
            'league_id' => $league->id,
            'name' => 'Copa de Prueba',
            'season' => '2026',
            'format' => 'cup',
            'status' => 'active',
        ]);

        return Elimination::query()->create([
            'tournament_id' => $tournament->id,
            'name' => $name,
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
            'order' => 1,
            'status' => 'scheduled',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Elimination $elimination, array $overrides = []): array
    {
        return array_merge([
            'elimination_id' => $elimination->id,
            'name' => 'Jornada 1',
            'date' => '2026-05-10',
            'order' => 1,
            'status' => 'scheduled',
        ], $overrides);
    }

    private function makeGame(Matchday $matchday, Tournament $tournament): Game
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
        $localId = DB::table('teams')->insertGetId([
            'locality_id' => $localityId,
            'name' => 'Equipo Local',
            'slug' => 'equipo-local',
        ]);
        $visitorId = DB::table('teams')->insertGetId([
            'locality_id' => $localityId,
            'name' => 'Equipo Visitante',
            'slug' => 'equipo-visitante',
        ]);

        return Game::query()->create([
            'tournament_id' => $tournament->id,
            'local_team_id' => $localId,
            'visitor_team_id' => $visitorId,
            'field_id' => $fieldId,
            'date_time' => '2026-05-10 18:00:00',
            'matchday_id' => $matchday->id,
            'status' => 'scheduled',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Game;
use App\Models\League;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeagueActiveValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_torneos_solo_muestra_y_acepta_ligas_activas(): void
    {
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        League::factory()->create(['name' => 'Liga Activa', 'is_active' => true]);
        $inactiveLeague = League::factory()->create(['name' => 'Liga Inactiva', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('tournaments.create'))
            ->assertOk()
            ->assertSee('Liga Activa')
            ->assertDontSee('Liga Inactiva');

        $this->actingAs($user)
            ->from(route('tournaments.create'))
            ->post(route('tournaments.store'), [
                'league_id' => $inactiveLeague->id,
                'name' => 'Torneo en Liga Inactiva',
                'format' => 'league',
                'has_return_leg' => '0',
                'status' => 'draft',
            ])
            ->assertRedirect(route('tournaments.create'))
            ->assertSessionHasErrors('league_id');

        $this->assertSame(0, Tournament::query()->count());
    }

    public function test_equipos_solo_muestra_y_acepta_ligas_activas(): void
    {
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $localityId = $this->createLocality();
        League::factory()->create(['name' => 'Liga Activa', 'is_active' => true]);
        $inactiveLeague = League::factory()->create(['name' => 'Liga Inactiva', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('teams.create'))
            ->assertOk()
            ->assertSee('Liga Activa')
            ->assertDontSee('Liga Inactiva');

        $this->actingAs($user)
            ->from(route('teams.create'))
            ->post(route('teams.store'), [
                'name' => 'Equipo Prueba',
                'locality_id' => $localityId,
                'league_id' => $inactiveLeague->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('teams.create'))
            ->assertSessionHasErrors('league_id');

        $this->assertSame(0, Team::query()->count());
    }

    public function test_al_editar_se_puede_conservar_la_liga_inactiva_pero_no_asignar_otra(): void
    {
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $currentLeague = League::factory()->create(['name' => 'Liga histórica', 'is_active' => false]);
        $otherLeague = League::factory()->create(['name' => 'Otra liga inactiva', 'is_active' => false]);
        $team = Team::query()->create([
            'name' => 'Equipo histórico',
            'slug' => 'equipo-historico',
            'locality_id' => $this->createLocality(),
            'league_id' => $currentLeague->id,
            'is_active' => false,
        ]);
        $tournament = Tournament::query()->create([
            'league_id' => $currentLeague->id,
            'name' => 'Torneo histórico',
            'format' => 'league',
            'status' => 'draft',
        ]);
        $this->actingAs($user);

        $submissions = [
            ['teams', $team, ['name' => $team->name, 'locality_id' => $team->locality_id, 'is_active' => '0']],
            ['tournaments', $tournament, [
                'name' => $tournament->name, 'format' => 'league', 'status' => 'draft', 'has_return_leg' => '0',
            ]],
        ];

        foreach ($submissions as [$module, $record, $data]) {
            $edit = route($module.'.edit', $record);
            $update = route($module.'.update', $record);
            $this->get($edit)->assertOk()->assertSee($currentLeague->name)->assertDontSee($otherLeague->name);
            $this->from($edit)->put($update, [...$data, 'league_id' => $otherLeague->id])
                ->assertSessionHasErrors('league_id');
            $this->put($update, [...$data, 'league_id' => $currentLeague->id])
                ->assertRedirect(route($module.'.index'));
            $this->assertSame($currentLeague->id, $record->fresh()->league_id);
        }
    }

    public function test_partidos_oculta_y_rechaza_torneos_y_equipos_de_ligas_inactivas(): void
    {
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $localityId = $this->createLocality();
        $field = Field::query()->create([
            'address_id' => DB::table('addresses')->value('id'),
            'name' => 'Cancha Central',
            'status' => 'available',
        ]);

        $activeLeague = League::factory()->create(['name' => 'Liga Activa', 'is_active' => true]);
        $inactiveLeague = League::factory()->create(['name' => 'Liga Inactiva', 'is_active' => false]);

        $activeTournament = Tournament::query()->create([
            'league_id' => $activeLeague->id,
            'name' => 'Torneo Activo',
            'format' => 'league',
            'has_return_leg' => false,
            'status' => 'active',
        ]);

        $inactiveTournament = Tournament::query()->create([
            'league_id' => $inactiveLeague->id,
            'name' => 'Torneo Inactivo',
            'format' => 'league',
            'has_return_leg' => false,
            'status' => 'active',
        ]);

        Team::query()->create([
            'locality_id' => $localityId,
            'league_id' => $inactiveLeague->id,
            'name' => 'Equipo Liga Inactiva',
            'slug' => 'equipo-liga-inactiva',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('matches.create'))
            ->assertOk()
            ->assertSee('Torneo Activo')
            ->assertDontSee('Torneo Inactivo')
            ->assertDontSee('Equipo Liga Inactiva');

        $this->actingAs($user)
            ->from(route('matches.create'))
            ->post(route('matches.store'), [
                'tournament_id' => $inactiveTournament->id,
                'local_team_name' => 'Local Uno',
                'visitor_team_name' => 'Visitante Dos',
                'field_name' => $field->name,
                'date_time' => now()->addDay()->format('Y-m-d\TH:i'),
                'status' => 'scheduled',
            ])
            ->assertRedirect(route('matches.create'))
            ->assertSessionHasErrors('tournament_id');

        $this->actingAs($user)
            ->from(route('matches.create'))
            ->post(route('matches.store'), [
                'tournament_id' => $activeTournament->id,
                'local_team_name' => 'Equipo Sin Guardar',
                'visitor_team_name' => 'Equipo Liga Inactiva',
                'field_name' => $field->name,
                'date_time' => now()->addDay()->format('Y-m-d\TH:i'),
                'status' => 'scheduled',
            ])
            ->assertRedirect(route('matches.create'))
            ->assertSessionHasErrors('visitor_team_name');

        $this->assertDatabaseMissing('teams', ['name' => 'Equipo Sin Guardar']);

        $inactiveTeam = Team::query()->where('name', 'Equipo Liga Inactiva')->firstOrFail();
        $visitor = Team::query()->create([
            'locality_id' => $localityId,
            'name' => 'Visitante sin liga',
            'slug' => 'visitante-sin-liga',
            'is_active' => true,
        ]);
        $game = Game::query()->create([
            'tournament_id' => $inactiveTournament->id,
            'local_team_id' => $inactiveTeam->id,
            'visitor_team_id' => $visitor->id,
            'field_id' => $field->id,
            'date_time' => now()->addDay(),
            'status' => 'scheduled',
        ]);

        $this->get(route('matches.edit', $game))->assertOk()->assertSee($inactiveTournament->name);
        $this->put(route('matches.update', $game), [
            'tournament_id' => $inactiveTournament->id,
            'local_team_name' => $inactiveTeam->name,
            'visitor_team_name' => $visitor->name,
            'field_name' => $field->name,
            'date_time' => $game->date_time->format('Y-m-d\TH:i'),
            'status' => 'scheduled',
        ])->assertRedirect(route('matches.index'));
        $this->assertSame($inactiveTournament->id, $game->fresh()->tournament_id);
    }

    public function test_cuadrangular_rechaza_equipos_de_ligas_inactivas(): void
    {
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $locality = $this->createLocality();
        $active = League::factory()->create(['is_active' => true]);
        $inactive = League::factory()->create(['is_active' => false]);
        $field = Field::query()->create([
            'address_id' => DB::table('addresses')->value('id'),
            'name' => 'Cancha Central',
            'status' => 'available',
        ]);
        $teams = collect(range(1, 4))->map(fn (int $index) => Team::query()->create([
            'locality_id' => $locality,
            'league_id' => $index === 4 ? $inactive->id : $active->id,
            'name' => "Equipo $index",
            'slug' => "equipo-$index",
            'is_active' => true,
        ]));
        $date = now('America/Mexico_City')->addDay()->toDateString();

        $this->actingAs($user)->from(route('tournaments.create'))->post(route('tournaments.store'), [
            'league_id' => $active->id,
            'name' => 'Cuadrangular',
            'format' => 'quadrangular',
            'has_return_leg' => '0',
            'status' => 'draft',
            'team_ids' => $teams->pluck('id')->all(),
            'field_id' => $field->id,
            'start_date' => $date,
            'end_date' => $date,
            'semifinal_1_time' => '12:00',
            'semifinal_2_time' => '14:00',
            'final_time' => '16:00',
        ])->assertRedirect(route('tournaments.create'))->assertSessionHasErrors('team_ids.3');

        $this->assertDatabaseCount('tournaments', 0);
    }

    private function createLocality(): int
    {
        $countryId = DB::table('countries')->insertGetId([
            'name' => 'México',
            'iso2_code' => 'MX',
            'created_at' => now(),
        ]);

        $divisionId = DB::table('admin_divisions')->insertGetId([
            'country_id' => $countryId,
            'name' => 'Jalisco',
            'created_at' => now(),
        ]);

        $municipalityId = DB::table('municipalities')->insertGetId([
            'admin_division_id' => $divisionId,
            'name' => 'Guadalajara',
            'created_at' => now(),
        ]);

        $localityId = DB::table('localities')->insertGetId([
            'municipality_id' => $municipalityId,
            'name' => 'Centro',
            'created_at' => now(),
        ]);

        DB::table('addresses')->insert([
            'name' => 'Estadio',
            'country_id' => $countryId,
            'admin_division_id' => $divisionId,
            'municipality_id' => $municipalityId,
            'locality_id' => $localityId,
            'line_1' => 'Calle 1',
            'created_at' => now(),
        ]);

        return $localityId;
    }
}

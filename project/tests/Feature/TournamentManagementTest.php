<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TournamentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_crear_un_torneo_con_tipo_y_estructura(): void
    {
        $user = User::factory()->create();
        $league = League::factory()->create();
        $teamIds = $this->createTeams($league, 8);

        $this->actingAs($user)
            ->post(route('tournaments.store'), [
                'league_id' => $league->id,
                'name' => 'Torneo de Prueba',
                'season' => '2026',
                'format' => 'group_stage',
                'start_date' => now()->addDay()->toDateString(),
                'end_date' => now()->addDays(10)->toDateString(),
                'teams_count' => 8,
                'groups_count' => 2,
                'qualifiers_per_group' => 2,
                'rounds_count' => null,
                'has_return_leg' => '1',
                'team_ids' => $teamIds,
                'status' => 'draft',
            ])
            ->assertRedirect(route('tournaments.index'));

        $tournament = Tournament::query()->firstOrFail();

        $this->assertSame('group_stage', $tournament->format);
        $this->assertSame(8, $tournament->teams_count);
        $this->assertSame(2, $tournament->groups_count);
        $this->assertSame(2, $tournament->qualifiers_per_group);
        $this->assertFalse($tournament->has_return_leg);
    }

    public function test_rechaza_un_tipo_de_torneo_invalido(): void
    {
        $user = User::factory()->create();
        $league = League::factory()->create();

        $this->actingAs($user)
            ->from(route('tournaments.create'))
            ->post(route('tournaments.store'), [
                'league_id' => $league->id,
                'name' => 'Torneo Inválido',
                'format' => 'tipo-que-no-existe',
                'has_return_leg' => '0',
                'status' => 'draft',
            ])
            ->assertRedirect(route('tournaments.create'))
            ->assertSessionHasErrors('format');

        $this->assertSame(0, Tournament::query()->count());
    }

    public function test_se_puede_editar_el_tipo_y_la_estructura_del_torneo(): void
    {
        $user = User::factory()->create();
        $league = League::factory()->create();
        $tournament = Tournament::query()->create([
            'league_id' => $league->id,
            'name' => 'Torneo Editable',
            'format' => 'league',
            'teams_count' => 16,
            'has_return_leg' => true,
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->from(route('tournaments.edit', $tournament))
            ->put(route('tournaments.update', $tournament), [
                'league_id' => $league->id,
                'name' => 'Torneo Editado',
                'format' => 'quadrangular',
                'teams_count' => 4,
                'has_return_leg' => '0',
                'status' => 'active',
            ])
            ->assertRedirect(route('tournaments.edit', $tournament))
            ->assertSessionHasErrors('format');

        $this
            ->put(route('tournaments.update', $tournament), [
                'league_id' => $league->id,
                'name' => 'Torneo Editado',
                'format' => 'cup',
                'teams_count' => 4,
                'has_return_leg' => '0',
                'status' => 'active',
            ])
            ->assertRedirect(route('tournaments.index'));

        $tournament->refresh();

        $this->assertSame('cup', $tournament->format);
        $this->assertSame(4, $tournament->teams_count);
        $this->assertFalse($tournament->has_return_leg);
        $this->assertSame('active', $tournament->status);
    }

    /**
     * @return array<int, int>
     */
    private function createTeams(League $league, int $count): array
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

        return collect(range(1, $count))->map(fn (int $index) => Team::query()->create([
            'locality_id' => $localityId,
            'league_id' => $league->id,
            'name' => 'Equipo de Prueba '.$index,
            'slug' => 'equipo-de-prueba-'.$index,
            'is_active' => true,
        ])->id)->all();
    }
}

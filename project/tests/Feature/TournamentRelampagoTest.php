<?php

namespace Tests\Feature;

use App\Models\Elimination;
use App\Models\Field;
use App\Models\Game;
use App\Models\League;
use App\Models\Matchday;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TournamentRelampagoTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_crear_un_torneo_relampago_y_jugar_hasta_el_campeon(): void
    {
        $user = User::factory()->create();
        [$league, $field, $teams] = $this->makeContext();

        $this->actingAs($user)
            ->post(route('tournaments.store'), [
                'league_id' => $league->id,
                'name' => 'Relámpago de Prueba',
                'season' => '2026',
                'format' => 'knockout',
                'teams_count' => 4,
                'has_return_leg' => '0',
                'start_date' => now()->addDay()->toDateString(),
                'end_date' => now()->addDays(2)->toDateString(),
                'status' => 'draft',
                'team_ids' => $teams->pluck('id')->all(),
                'field_ids' => [$field->id],
                'game_time' => '09:00',
                'match_duration' => 40,
            ])
            ->assertRedirect(route('tournaments.index'))
            ->assertSessionHas('success');

        $tournament = Tournament::query()->where('name', 'Relámpago de Prueba')->firstOrFail();

        $this->assertSame('knockout', $tournament->format);
        $this->assertSame('draft', $tournament->status);
        $this->assertSame(4, $tournament->teams_count);
        $this->assertCount(4, $tournament->teams);

        $elimination = Elimination::query()->where('tournament_id', $tournament->id)->firstOrFail();
        $this->assertSame('Eliminatoria 1', $elimination->name);
        $this->assertSame(1, Matchday::query()->where('elimination_id', $elimination->id)->count());

        $firstRound = Game::query()->where('tournament_id', $tournament->id)->orderBy('id')->get();
        $this->assertCount(2, $firstRound);
        $this->assertTrue($firstRound->every(fn (Game $game) => $game->matchday_id !== null));
        $this->assertTrue($firstRound->every(fn (Game $game) => $game->matchday === 1));
        $this->assertTrue($firstRound->every(fn (Game $game) => $game->status === 'scheduled'));
        $this->assertTrue($firstRound->every(fn (Game $game) => $game->local_team_id && $game->visitor_team_id));

        $this->actingAs($user)
            ->post(route('tournaments.activate', $tournament))
            ->assertRedirect(route('tournaments.show', $tournament));

        $this->assertSame('active', $tournament->fresh()->status);

        [$first, $second] = $firstRound;

        $this->actingAs($user)
            ->post(route('tournaments.games.score', [$tournament, $first]), [
                'local_goals' => 2,
                'visitor_goals' => 0,
            ])
            ->assertRedirect(route('tournaments.show', $tournament));

        $this->actingAs($user)
            ->post(route('tournaments.games.score', [$tournament, $second]), [
                'local_goals' => 0,
                'visitor_goals' => 1,
            ])
            ->assertRedirect(route('tournaments.show', $tournament));

        $this->actingAs($user)
            ->post(route('tournaments.advance', $tournament))
            ->assertRedirect(route('tournaments.show', $tournament))
            ->assertSessionHas('success');

        $final = Game::query()
            ->where('tournament_id', $tournament->id)
            ->where('matchday', 2)
            ->firstOrFail();

        $this->assertSame($first->local_team_id, $final->local_team_id);
        $this->assertSame($second->visitor_team_id, $final->visitor_team_id);

        $this->actingAs($user)
            ->post(route('tournaments.games.score', [$tournament, $final]), [
                'local_goals' => 3,
                'visitor_goals' => 1,
            ])
            ->assertRedirect(route('tournaments.show', $tournament));

        $this->actingAs($user)
            ->post(route('tournaments.advance', $tournament))
            ->assertRedirect(route('tournaments.show', $tournament))
            ->assertSessionHas('success');

        $this->assertSame('finished', $tournament->fresh()->status);

        $this->actingAs($user)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Campeón del Torneo Relámpago')
            ->assertSee($first->localTeam->name);
    }

    public function test_no_permite_avanzar_con_empates_en_relampago(): void
    {
        $user = User::factory()->create();
        [$league, $field, $teams] = $this->makeContext();

        $this->actingAs($user)->post(route('tournaments.store'), [
            'league_id' => $league->id,
            'name' => 'Relámpago con Empate',
            'format' => 'knockout',
            'teams_count' => 4,
            'has_return_leg' => '0',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'status' => 'draft',
            'team_ids' => $teams->pluck('id')->all(),
            'field_ids' => [$field->id],
            'game_time' => '09:00',
        ]);

        $tournament = Tournament::query()->where('name', 'Relámpago con Empate')->firstOrFail();

        $this->actingAs($user)->post(route('tournaments.activate', $tournament));

        $games = Game::query()->where('tournament_id', $tournament->id)->orderBy('id')->get();

        foreach ($games as $game) {
            $this->actingAs($user)->post(route('tournaments.games.score', [$tournament, $game]), [
                'local_goals' => 1,
                'visitor_goals' => 1,
            ]);
        }

        $this->actingAs($user)
            ->from(route('tournaments.show', $tournament))
            ->post(route('tournaments.advance', $tournament))
            ->assertRedirect(route('tournaments.show', $tournament))
            ->assertSessionHasErrors('ronda');

        $this->assertSame(2, Game::query()->where('tournament_id', $tournament->id)->count());
    }

    /**
     * @return array{0: League, 1: Field, 2: Collection<int, Team>}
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

        $field = Field::query()->create([
            'address_id' => $addressId,
            'name' => 'Cancha Relámpago',
            'status' => 'available',
        ]);

        $league = League::factory()->create();

        $teams = collect(range(1, 4))->map(fn (int $index) => Team::query()->create([
            'locality_id' => $localityId,
            'league_id' => $league->id,
            'field_id' => $field->id,
            'name' => 'Equipo Relámpago '.$index,
            'slug' => 'equipo-relampago-'.$index,
            'is_active' => true,
        ]));

        return [$league, $field, $teams];
    }
}

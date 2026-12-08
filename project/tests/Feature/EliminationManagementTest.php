<?php

namespace Tests\Feature;

use App\Models\Elimination;
use App\Models\League;
use App\Models\Matchday;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EliminationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invitado_no_entra_al_crud_de_eliminatorias(): void
    {
        $this->get(route('eliminations.index'))->assertRedirect(route('login'));
        $this->get(route('eliminations.create'))->assertRedirect(route('login'));
    }

    public function test_el_menu_de_gestion_muestra_eliminatorias_y_jornadas(): void
    {
        $admin = User::factory()->create([
            'email' => User::BOOTSTRAP_ADMIN_EMAIL,
        ]);

        $this->actingAs($admin)
            ->get(route('eliminations.index'))
            ->assertOk()
            ->assertSee(route('eliminations.index'))
            ->assertSee(route('matchdays.index'));
    }

    public function test_se_puede_crear_una_eliminatoria_con_los_campos_de_la_tabla(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();

        $this->actingAs($user)
            ->post(route('eliminations.store'), $this->payload($tournament))
            ->assertRedirect(route('eliminations.index'))
            ->assertSessionHas('status', 'Eliminatoria creada.');

        $elimination = Elimination::query()->firstOrFail();

        $this->assertSame($tournament->id, $elimination->tournament_id);
        $this->assertSame('Cuartos de final', $elimination->name);
        $this->assertSame('2026-05-01', $elimination->start_date->format('Y-m-d'));
        $this->assertSame('2026-05-31', $elimination->end_date->format('Y-m-d'));
        $this->assertSame(1, $elimination->order);
        $this->assertSame('scheduled', $elimination->status);
        $this->assertSame($tournament->id, $elimination->tournament->id);
    }

    public function test_se_puede_actualizar_una_eliminatoria(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();
        $elimination = Elimination::query()->create($this->payload($tournament));

        $this->actingAs($user)
            ->put(route('eliminations.update', $elimination), $this->payload($tournament, [
                'name' => 'Semifinal',
                'order' => 2,
                'status' => 'in_progress',
            ]))
            ->assertRedirect(route('eliminations.index'))
            ->assertSessionHas('status', 'Eliminatoria actualizada.');

        $elimination->refresh();

        $this->assertSame('Semifinal', $elimination->name);
        $this->assertSame(2, $elimination->order);
        $this->assertSame('in_progress', $elimination->status);
    }

    public function test_rechaza_un_nombre_repetido_dentro_del_mismo_torneo(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();
        Elimination::query()->create($this->payload($tournament));

        $this->actingAs($user)
            ->from(route('eliminations.create'))
            ->post(route('eliminations.store'), $this->payload($tournament))
            ->assertRedirect(route('eliminations.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Elimination::query()->count());
    }

    public function test_permite_el_mismo_nombre_en_torneos_diferentes(): void
    {
        $user = User::factory()->create();
        $first = $this->makeTournament('Copa Uno');
        $second = $this->makeTournament('Copa Dos');
        Elimination::query()->create($this->payload($first));

        $this->actingAs($user)
            ->post(route('eliminations.store'), $this->payload($second))
            ->assertRedirect(route('eliminations.index'));

        $this->assertSame(2, Elimination::query()->count());
    }

    public function test_rechaza_una_fecha_de_fin_anterior_al_inicio(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();

        $this->actingAs($user)
            ->from(route('eliminations.create'))
            ->post(route('eliminations.store'), $this->payload($tournament, [
                'start_date' => '2026-05-20',
                'end_date' => '2026-05-10',
            ]))
            ->assertRedirect(route('eliminations.create'))
            ->assertSessionHasErrors('end_date');

        $this->assertSame(0, Elimination::query()->count());
    }

    public function test_no_elimina_una_eliminatoria_con_jornadas(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();
        $elimination = Elimination::query()->create($this->payload($tournament));
        Matchday::query()->create([
            'elimination_id' => $elimination->id,
            'name' => 'Jornada 1',
            'date' => '2026-05-10',
            'order' => 1,
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->from(route('eliminations.index'))
            ->delete(route('eliminations.destroy-selected'), ['ids' => [$elimination->id]])
            ->assertRedirect(route('eliminations.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('eliminations', ['id' => $elimination->id]);
    }

    public function test_elimina_una_eliminatoria_sin_jornadas(): void
    {
        $user = User::factory()->create();
        $tournament = $this->makeTournament();
        $elimination = Elimination::query()->create($this->payload($tournament));

        $this->actingAs($user)
            ->delete(route('eliminations.destroy-selected'), ['ids' => [$elimination->id]])
            ->assertRedirect(route('eliminations.index'))
            ->assertSessionHas('status', 'Eliminatoria eliminada.');

        $this->assertDatabaseMissing('eliminations', ['id' => $elimination->id]);
    }

    public function test_el_listado_se_puede_filtrar_por_torneo(): void
    {
        $user = User::factory()->create();
        $first = $this->makeTournament('Copa Uno');
        $second = $this->makeTournament('Copa Dos');
        Elimination::query()->create($this->payload($first, ['name' => 'Cuartos Copa Uno']));
        Elimination::query()->create($this->payload($second, ['name' => 'Cuartos Copa Dos']));

        $this->actingAs($user)
            ->get(route('eliminations.index', ['tournament_id' => $first->id]))
            ->assertOk()
            ->assertSee('Cuartos Copa Uno')
            ->assertDontSee('Cuartos Copa Dos');
    }

    private function makeTournament(string $name = 'Copa de Prueba'): Tournament
    {
        $league = League::factory()->create();

        return Tournament::query()->create([
            'league_id' => $league->id,
            'name' => $name,
            'season' => '2026',
            'format' => 'cup',
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Tournament $tournament, array $overrides = []): array
    {
        return array_merge([
            'tournament_id' => $tournament->id,
            'name' => 'Cuartos de final',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
            'order' => 1,
            'status' => 'scheduled',
        ], $overrides);
    }
}

<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_crear_un_torneo_con_tipo_y_estructura(): void
    {
        $user = User::factory()->create();
        $league = League::factory()->create();

        $this->actingAs($user)
            ->post(route('tournaments.store'), [
                'league_id' => $league->id,
                'name' => 'Torneo de Prueba',
                'season' => '2026',
                'format' => 'group_stage',
                'teams_count' => 8,
                'groups_count' => 2,
                'qualifiers_per_group' => 2,
                'rounds_count' => null,
                'has_return_leg' => '1',
                'status' => 'draft',
            ])
            ->assertRedirect(route('tournaments.index'));

        $tournament = Tournament::query()->firstOrFail();

        $this->assertSame('group_stage', $tournament->format);
        $this->assertSame(8, $tournament->teams_count);
        $this->assertSame(2, $tournament->groups_count);
        $this->assertSame(2, $tournament->qualifiers_per_group);
        $this->assertTrue($tournament->has_return_leg);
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
                'format' => 'knockout',
                'teams_count' => 4,
                'has_return_leg' => '0',
                'status' => 'active',
            ])
            ->assertRedirect(route('tournaments.index'));

        $tournament->refresh();

        $this->assertSame('knockout', $tournament->format);
        $this->assertSame(4, $tournament->teams_count);
        $this->assertFalse($tournament->has_return_leg);
        $this->assertSame('active', $tournament->status);
    }
}

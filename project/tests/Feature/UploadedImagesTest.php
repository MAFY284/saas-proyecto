<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadedImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_logo_de_un_equipo_se_guarda_en_img_equipos(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $country = Country::create(['name' => 'México', 'iso2_code' => 'MX']);
        $divisionId = DB::table('admin_divisions')->insertGetId([
            'country_id' => $country->id,
            'name' => 'Estado de México',
        ]);
        $municipalityId = DB::table('municipalities')->insertGetId([
            'admin_division_id' => $divisionId,
            'name' => 'Toluca',
        ]);
        $localityId = DB::table('localities')->insertGetId([
            'municipality_id' => $municipalityId,
            'name' => 'Toluca',
        ]);

        $this->actingAs($user)
            ->post(route('teams.store'), [
                'name' => 'Equipo de prueba',
                'locality_id' => $localityId,
                'is_active' => '1',
                'logo_url' => UploadedFile::fake()->image('logo.png'),
            ])
            ->assertRedirect(route('teams.index'));

        $team = Team::query()->sole();
        $this->assertStringStartsWith('img/equipos/', $team->logo_url);
        Storage::disk('public')->assertExists($team->logo_url);
        $this->get(route('teams.edit', $team))
            ->assertOk()
            ->assertSee('/storage/'.$team->logo_url);
    }

    public function test_la_foto_de_un_jugador_se_guarda_en_img_jugadores(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);

        $this->actingAs($user)
            ->post(route('players.store'), [
                'first_name' => 'Ana',
                'last_name' => 'Ruiz',
                'status' => 'active',
                'captain' => false,
                'photo' => UploadedFile::fake()->image('foto.png'),
            ])
            ->assertRedirect(route('players.index'));

        $player = Player::query()->sole();
        $this->assertStringStartsWith('img/jugadores/', $player->photo_url);
        Storage::disk('public')->assertExists($player->photo_url);
        $this->get(route('players.index'))
            ->assertOk()
            ->assertSee('/storage/'.$player->photo_url);
        $this->get(route('players.edit', $player))
            ->assertOk()
            ->assertSee('name="remove_photo"', false)
            ->assertSee('/storage/'.$player->photo_url);
    }
}

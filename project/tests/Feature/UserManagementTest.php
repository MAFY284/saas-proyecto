<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invitado_no_entra_al_crud_de_usuarios(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
        $this->get(route('users.create'))->assertRedirect(route('login'));
    }

    public function test_la_busqueda_en_vivo_filtra_desde_una_letra_y_actualiza_la_paginacion(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        User::factory()->count(8)->create(['name' => 'Ana']);
        $other = User::factory()->create(['name' => 'Bruno', 'email' => 'bruno@demo.test']);
        $url = route('users.index', ['q' => 'A']);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Ana')->assertDontSee($other->email);

        $response = $this->getJson($url)->assertOk()->assertJsonPath('total', 9);
        $this->assertStringContainsString('Ana', $response->json('rows'));
        $this->assertStringNotContainsString($other->email, $response->json('rows'));
        $this->assertStringContainsString('q=A&amp;page=2', $response->json('pagination'));

        $this->getJson(route('users.index'))->assertOk()->assertJsonPath('total', 10);
    }

    public function test_el_admin_puede_desactivar_varios_usuarios_sin_eliminarlos(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $users = User::factory()->count(2)->create(['is_active' => true]);

        $this->actingAs($admin)->post(route('users.process'), ['ids' => [$admin->id, $users[0]->id]])->assertForbidden();
        $this->assertTrue($users[0]->refresh()->is_active);

        $this->post(route('users.process'), ['ids' => $users->modelKeys()])
            ->assertRedirect(route('users.index'))->assertSessionHas('status', '2 usuarios desactivados.');

        foreach ($users as $user) {
            $this->assertFalse($user->refresh()->is_active);
        }
        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_se_puede_crear_un_usuario_con_los_campos_de_la_tabla(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $language = Language::factory()->create();

        $this->actingAs($actor)
            ->post(route('users.store'), $this->userPayload([
                'language_id' => $language->id,
                'email' => 'ana.ruiz@example.com',
                'phone' => '5551234567',
                'is_active' => '1',
            ]))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status', 'Usuario creado.');

        $created = User::query()->where('email', 'ana.ruiz@example.com')->first();

        $this->assertNotNull($created);
        $this->assertSame('Ana', $created->first_name);
        $this->assertSame('Ruiz', $created->last_name);
        $this->assertSame('Ana Ruiz', $created->name);
        $this->assertSame('5551234567', $created->phone);
        $this->assertSame('America/Mexico_City', $created->time_zone);
        $this->assertSame($language->id, $created->language_id);
        $this->assertTrue($created->is_active);
        $this->assertTrue(Hash::check('password123', $created->password));
    }

    public function test_crear_usuario_rechaza_cada_restriccion_de_campo(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        User::factory()->create(['email' => 'ana.ruiz@example.com']);

        $tooLongName = str_repeat('a', 51);

        $cases = [
            ['first_name', ['first_name' => ''], 'El nombre es obligatorio.'],
            ['last_name', ['last_name' => ''], 'El apellido es obligatorio.'],
            ['name', ['name' => ''], 'El nombre visible es obligatorio.'],
            ['first_name', ['first_name' => 'A'], 'El nombre debe tener al menos 2 caracteres.'],
            ['last_name', ['last_name' => 'A'], 'El apellido debe tener al menos 2 caracteres.'],
            ['name', ['name' => 'A'], 'El nombre visible debe tener al menos 2 caracteres.'],
            ['first_name', ['first_name' => $tooLongName], 'El nombre no puede superar 50 caracteres.'],
            ['last_name', ['last_name' => $tooLongName], 'El apellido no puede superar 50 caracteres.'],
            ['name', ['name' => $tooLongName], 'El nombre visible no puede superar 50 caracteres.'],
            ['email', ['email' => ''], 'El email es obligatorio.'],
            ['email', ['email' => 'no-es-correo'], 'El email debe contener exactamente un símbolo @.'],
            ['email', ['email' => 'ana.ruiz@example.com'], 'El email ya está en uso.'],
            ['phone', ['phone' => str_repeat('1', 51)], 'El teléfono no puede superar 50 caracteres.'],
            ['time_zone', ['time_zone' => ''], 'La zona horaria es obligatoria.'],
            ['time_zone', ['time_zone' => 'No/Existe'], 'La zona horaria no es válida.'],
            ['is_active', ['is_active' => null], null],
            ['is_active', ['is_active' => 'quizas'], null],
            ['password', ['password' => ''], 'El password es obligatorio.'],
            ['password', ['password' => 'corta'], 'El password debe tener al menos 8 caracteres.'],
            ['language_id', ['language_id' => ''], 'El idioma es obligatorio.'],
            ['language_id', ['language_id' => 99999], 'El idioma no es válido.'],
            ['avatar', ['avatar' => UploadedFile::fake()->create('notas.pdf', 20, 'application/pdf')], 'El archivo debe ser una imagen.'],
            ['avatar', ['avatar' => UploadedFile::fake()->image('foto.jpg')->size(3000)], 'La imagen no puede superar 2 MB.'],
        ];

        foreach ($cases as [$field, $override, $message]) {
            $before = User::query()->count();

            $response = $this->actingAs($actor)
                ->from(route('users.create'))
                ->post(route('users.store'), $this->userPayload($override));

            $response->assertRedirect(route('users.create'));
            $response->assertSessionHasErrors(
                $message === null ? [$field] : [$field => $message]
            );

            $this->assertSame(
                $before,
                User::query()->count(),
                "Se creó un usuario con {$field} inválido."
            );
        }
    }

    public function test_editar_sin_password_conserva_la_contrasena_y_actualiza_los_demas_campos(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $user = User::factory()->create([
            'email' => 'ana.ruiz@example.com',
            'phone' => '111',
            'is_active' => true,
        ]);
        $hash = $user->password;

        $this->actingAs($actor)
            ->put(route('users.update', $user), $this->userPayload([
                'email' => 'ana.ruiz@example.com',
                'phone' => '5559999',
                'is_active' => '0',
                'password' => '',
            ]))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status', 'Usuario actualizado.');

        $user->refresh();

        $this->assertSame($hash, $user->password);
        $this->assertSame('5559999', $user->phone);
        $this->assertFalse($user->is_active);
    }

    public function test_el_administrador_principal_conserva_su_cuenta_activa(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);

        $this->actingAs($admin)
            ->get(route('users.edit', $admin))
            ->assertOk()
            ->assertSee('La cuenta de administrador principal debe permanecer activa.');

        $this->put(route('users.update', $admin), $this->userPayload([
            'email' => $admin->email,
            'is_active' => '0',
            'password' => '',
        ]))->assertRedirect(route('users.index'));

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_editar_rechaza_correos_invalidos_y_duplicados(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $user = User::factory()->create(['email' => 'ana.ruiz@example.com']);
        $other = User::factory()->create(['email' => 'otro@example.com']);

        foreach (['ana@gmail', $other->email] as $email) {
            $this->actingAs($actor)
                ->from(route('users.edit', $user))
                ->put(route('users.update', $user), $this->userPayload([
                    'email' => $email,
                    'password' => '',
                ]))
                ->assertRedirect(route('users.edit', $user))
                ->assertSessionHasErrors('email');
        }
    }

    public function test_se_puede_eliminar_otro_usuario_pero_no_la_propia_cuenta(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $other = User::factory()->create();

        $this->actingAs($actor)
            ->delete(route('users.destroy'), ['ids' => [$actor->id]])
            ->assertSessionHas('error');

        $this->assertModelExists($actor);

        $this->actingAs($actor)
            ->delete(route('users.destroy'), ['ids' => [$other->id]])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status', 'Usuario eliminado.');

        $this->assertModelMissing($other);
        $this->assertModelExists($actor);
    }

    public function test_guardar_como_administrador_quita_los_tipos_asignados(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $user = User::factory()->create();
        $player = Role::factory()->create(['name' => 'Jugador', 'slug' => 'jugador']);
        $referee = Role::factory()->create(['name' => 'Árbitro', 'slug' => 'arbitro']);
        $untouched = Role::factory()->create(['name' => 'Tipo inactivo', 'is_active' => false]);
        $payload = $this->userPayload(['email' => $user->email]);

        $this->actingAs($actor)->get(route('users.edit', $user))
            ->assertOk()->assertSee('name="participant_role_ids[]"', false)
            ->assertDontSee($untouched->name);

        $this->put(route('users.update', $user), [
            ...$payload,
            'participant_types_present' => '1',
            'participant_role_ids' => [$player->id, $referee->id],
        ])->assertRedirect(route('users.index'));

        $this->assertEqualsCanonicalizing([$player->id, $referee->id], $user->participantRoles()->modelKeys());
        $this->get(route('users.index'))->assertSee('Jugador')->assertSee('Árbitro');

        $this->put(route('users.update', $user), [...$payload, 'is_admin' => true])
            ->assertRedirect(route('users.index'));

        $this->assertTrue($user->fresh()->isAdmin());
        $this->assertTrue($user->fresh()->participantRoles()->isEmpty());
        $response = $this->get(route('users.edit', $user))->assertOk();
        $this->assertMatchesRegularExpression('/<fieldset[^>]*id="participant-types-fields"[^>]*\bdisabled\b/', $response->getContent());

        $this->put(route('users.update', $user), [
            ...$payload,
            'is_admin' => true,
            'participant_role_ids' => [$player->id],
        ])->assertRedirect(route('users.index'));
        $this->assertTrue($user->fresh()->participantRoles()->isEmpty());

        $this->put(route('users.update', $user), [
            ...$payload,
            'participant_role_ids' => [Role::query()->where('slug', Role::ADMIN_SLUG)->value('id')],
        ])->assertSessionHasErrors('participant_role_ids.0');

        $this->put(route('users.update', $user), [...$payload, 'is_admin' => false])
            ->assertRedirect(route('users.index'));

        $this->assertFalse($user->fresh()->isAdmin());
        $this->assertSame('—', $user->participantTypesLabel());
    }

    public function test_solo_se_puede_cambiar_el_rol_de_administrador_de_una_cuenta_activa(): void
    {
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $user = User::factory()->create(['is_active' => false]);
        $payload = $this->userPayload(['email' => $user->email]);

        $response = $this->actingAs($actor)->get(route('users.edit', $user))->assertOk();
        $this->assertMatchesRegularExpression('/<input\b[^>]*id="is_admin"[^>]*\bdisabled\b/', $response->getContent());

        $this->put(route('users.update', $user), [...$payload, 'is_active' => '0', 'is_admin' => '1'])
            ->assertSessionHasErrors('is_admin');
        $this->assertFalse($user->fresh()->isAdmin());

        $this->put(route('users.update', $user), [...$payload, 'is_admin' => '1'])
            ->assertRedirect(route('users.index'));
        $this->assertTrue($user->fresh()->isAdmin());

        $this->put(route('users.update', $user), [...$payload, 'is_active' => '0'])
            ->assertRedirect(route('users.index'));
        $this->assertFalse($user->fresh()->is_active);
        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_se_puede_reemplazar_y_eliminar_la_foto_de_un_usuario(): void
    {
        $storage = Storage::fake('public');
        $oldPath = 'avatars/old.png';
        $storage->put($oldPath, 'foto anterior');
        $actor = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $user = User::factory()->create(['avatar' => $oldPath]);
        $payload = $this->userPayload(['email' => $user->email]);

        $this->actingAs($actor)
            ->get(route('users.edit', $user))
            ->assertOk()
            ->assertSee('data-photo-upload', false)
            ->assertSee('name="remove_avatar"', false)
            ->assertSee('/storage/'.$oldPath);

        $this->put(route('users.update', $user), [
            ...$payload,
            'avatar' => UploadedFile::fake()->image('perfil.png'),
        ])->assertRedirect(route('users.index'));

        $avatar = $user->fresh()->avatar;
        $this->assertStringStartsWith('img/usuarios/', $avatar);
        $storage->assertExists($avatar);
        $storage->assertMissing($oldPath);

        $this->put(route('users.update', $user), [...$payload, 'remove_avatar' => '1'])
            ->assertRedirect(route('users.index'));
        $this->assertNull($user->fresh()->avatar);
        $storage->assertMissing($avatar);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function userPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Ana',
            'last_name' => 'Ruiz',
            'name' => 'Ana Ruiz',
            'email' => 'ana.nueva@example.com',
            'phone' => '',
            'language_id' => Language::factory()->create()->id,
            'time_zone' => 'America/Mexico_City',
            'is_active' => '1',
            'password' => 'password123',
        ], $overrides);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_login_correcto_entra_y_vuelve_al_inicio(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/login', [
            'email' => 'ana@example.com',
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_el_login_incorrecto_no_inicia_sesion(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->from('/login')
            ->post('/login', [
                'email' => 'ana@example.com',
                'password' => 'incorrecta',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_una_cuenta_inactiva_no_puede_iniciar_sesion_hasta_reactivarse(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $credentials = [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ];

        $this->from('/login')
            ->post('/login', $credentials)
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Credenciales incorrectas.']);

        $this->assertGuest();

        $user->update(['is_active' => true]);

        $this->post('/login', $credentials)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_desactivar_la_cuenta_cierra_la_sesion_en_la_siguiente_peticion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('teams.index'))->assertOk();

        $user->update(['is_active' => false]);

        $this->get(route('teams.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_cerrar_sesion_vuelve_al_inicio_para_invitados(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('home'));

        $this->get('/')
            ->assertOk()
            ->assertSee('Registro')
            ->assertDontSee('Cerrar sesión');

        $this->assertGuest();
    }

    public function test_el_registro_crea_el_usuario_e_inicia_sesion(): void
    {
        $this->post('/register', [
            'name' => 'Ana Ruiz',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Ana Ruiz',
            'first_name' => 'Ana',
            'last_name' => 'Ruiz',
            'email' => 'ana@example.com',
            'is_active' => true,
        ]);
    }

    public function test_el_registro_rechaza_correos_sin_terminacion_de_dominio(): void
    {
        $this->from('/register')
            ->post('/register', [
                'name' => 'Ana Ruiz',
                'email' => 'ana@gmail',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');
    }

    public function test_el_registro_rechaza_espacios_alrededor_del_correo(): void
    {
        $this->from('/register')
            ->post('/register', [
                'name' => 'Ana Ruiz',
                'email' => ' ana@example.com ',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');
    }

    public function test_el_registro_rechaza_correos_duplicados(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->from('/register')
            ->post('/register', [
                'name' => 'Ana Ruiz',
                'email' => 'ana@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');
    }

    public function test_el_registro_requiere_un_nombre_de_2_a_50_caracteres(): void
    {
        foreach (['A', str_repeat('A', 51)] as $name) {
            $this->from('/register')
                ->post('/register', [
                    'name' => $name,
                    'email' => 'ana@example.com',
                    'password' => 'password123',
                    'password_confirmation' => 'password123',
                ])
                ->assertRedirect('/register')
                ->assertSessionHasErrors('name');
        }
    }
}

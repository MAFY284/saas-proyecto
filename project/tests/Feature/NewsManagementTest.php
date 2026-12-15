<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\NewsArticle;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewsManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_admin_guarda_publica_retira_y_elimina_una_noticia(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $league = League::factory()->create(['name' => 'Liga del Norte']);
        $payload = [
            'title' => 'Halcones ganó la Liga del Norte',
            'body' => 'Halcones celebró su campeonato con la afición.',
            'league_id' => $league->id,
            'publish' => '0',
        ];

        $this->actingAs($admin)->get(route('news.create'))
            ->assertOk()->assertSee('Liga del Norte')->assertSee('Imagen principal')->assertDontSee('Usar plantilla de campeón');
        $this->post(route('news.store'), $payload)->assertRedirect(route('news.index'));

        $article = NewsArticle::query()->sole();
        $this->assertTrue($article->league->is($league));
        $this->get(route('news.index', ['q' => 'Halcones']))->assertOk()->assertSee('Borrador');
        $this->get(route('home'))->assertDontSee($payload['title']);
        $this->get(route('news.show', $article))->assertNotFound();

        $this->get(route('news.edit', $article))->assertOk()->assertSee($payload['title']);
        $this->put(route('news.update', $article), array_replace($payload, ['publish' => '1']))
            ->assertRedirect(route('news.index'));

        $this->get(route('home'))->assertSee($payload['title'])->assertSee(route('news.show', $article))->assertDontSee($payload['body']);
        $this->get(route('news.show', $article))->assertOk()->assertSee($payload['body']);

        $this->put(route('news.update', $article), $payload)->assertRedirect(route('news.index'));
        $this->get(route('news.show', $article))->assertNotFound();

        $this->delete(route('news.destroy', $article))->assertRedirect(route('news.index'));
        $this->assertModelMissing($article);
    }

    public function test_las_noticias_publicadas_aparecen_ordenadas_y_con_el_texto_escapado_para_invitados(): void
    {
        $newest = NewsArticle::factory()->published()->create(['title' => 'Final de temporada', 'body' => '<strong>Resultado</strong>']);
        $older = NewsArticle::factory()->published()->create(['title' => 'Inicio de temporada', 'published_at' => now()->subDay()]);
        $draft = NewsArticle::factory()->create(['title' => 'Anuncio sin publicar']);

        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder([$newest->title, $older->title])
            ->assertSee('data-news-select="1"', false)
            ->assertDontSee($draft->title);

        $this->get(route('news.show', $newest))->assertOk()
            ->assertSee($newest->body)
            ->assertDontSee($newest->body, false);
    }

    public function test_la_vista_en_cascada_enlaza_a_las_noticias_y_conserva_la_vista_al_paginar(): void
    {
        $articles = NewsArticle::factory()->published()->count(21)->create();
        $draft = NewsArticle::factory()->create();

        $this->get(route('home', ['vista' => 'cascada']))->assertOk()
            ->assertSee('data-news-cascade', false)
            ->assertSee('Elegir noticia')
            ->assertSee('aria-label="Vista Cascada"', false)
            ->assertDontSee('Pausar')
            ->assertSee(route('news.show', $articles->last()))
            ->assertSee(route('home', ['vista' => 'cascada', 'page' => 2]))
            ->assertDontSee('data-news-slide', false)
            ->assertDontSee($draft->title)
            ->assertDontSee($articles->last()->body);

        $this->get(route('home', ['vista' => 'cascada', 'page' => 2]))->assertOk()
            ->assertSee(route('news.show', $articles->first()));
    }

    public function test_los_permisos_generales_no_permiten_editar_y_el_admin_puede_otorgar_acceso_a_noticias(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $editor = User::factory()->create();
        $role = Role::factory()->create(['slug' => 'editorial']);
        $editor->roles()->attach($role);
        $role->permissions()->attach(Permission::create([
            'resource' => 'editorial_sistema',
            'can_read' => true,
            'can_write' => true,
            'can_create' => true,
            'can_delete' => true,
        ]));
        $article = NewsArticle::factory()->create();
        $update = ['title' => 'Título revisado', 'body' => $article->body, 'publish' => '0'];

        $this->get(route('news.index'))->assertRedirect(route('login'));
        $this->actingAs($editor)->put(route('news.update', $article), $update)->assertForbidden();

        $this->actingAs($admin)->put(route('access.update', 'role-'.$role->id), [
            'permissions' => ['news' => ['read' => true, 'write' => true]],
        ])->assertRedirect(route('access.index'));

        $this->actingAs($editor)->get(route('news.index'))->assertOk()->assertSee(route('news.edit', $article));
        $this->put(route('news.update', $article), $update)->assertRedirect(route('news.index'));
        $this->assertSame('Título revisado', $article->refresh()->title);
        $this->delete(route('news.destroy', $article))->assertForbidden();
        $this->delete(route('news.destroy-selected'), ['ids' => [$article->id]])->assertForbidden();
    }

    public function test_el_admin_elimina_varias_noticias_y_sus_portadas(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $selected = NewsArticle::factory()->count(2)->create();
        $remaining = NewsArticle::factory()->create();

        foreach ($selected->concat([$remaining]) as $article) {
            $cover = "img/noticias/{$article->id}.png";
            Storage::disk('public')->put($cover, 'imagen');
            $article->update(['cover_path' => $cover]);
        }

        $this->actingAs($admin)->get(route('news.index'))->assertOk()->assertSee('name="ids[]"', false);
        $this->delete(route('news.destroy-selected'), ['ids' => $selected->modelKeys()])
            ->assertRedirect(route('news.index'))->assertSessionHas('status', '2 noticias eliminadas.');

        foreach ($selected as $article) {
            $this->assertModelMissing($article);
            Storage::disk('public')->assertMissing($article->cover_path);
        }

        $this->assertModelExists($remaining);
        Storage::disk('public')->assertExists($remaining->cover_path);
    }

    public function test_el_editor_debe_enviar_contenido_y_referencias_que_existan(): void
    {
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);

        $this->actingAs($admin)->post(route('news.store'), [
            'title' => '',
            'body' => '',
            'league_id' => 123,
            'tournament_id' => 456,
            'team_id' => 789,
            'cover' => UploadedFile::fake()->create('documento.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors(['title', 'body', 'league_id', 'tournament_id', 'team_id', 'cover']);

        $this->assertDatabaseCount('news_articles', 0);
    }

    public function test_la_imagen_principal_se_muestra_y_puede_reemplazarse_o_quitarse(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['email' => User::BOOTSTRAP_ADMIN_EMAIL]);
        $league = League::factory()->create(['logo_url' => 'img/ligas/escudo.png']);
        $payload = ['title' => 'La final de la liga', 'body' => 'Crónica de la final.', 'publish' => '1', 'league_id' => $league->id];

        $this->actingAs($admin)->post(route('news.store'), [
            ...$payload, 'cover' => UploadedFile::fake()->image('final.jpg')->size(25 * 1024),
        ])->assertRedirect(route('news.index'));

        $article = NewsArticle::query()->sole();
        $firstCover = $article->cover_path;
        $this->assertStringStartsWith('img/noticias/', $firstCover);
        Storage::disk('public')->assertExists($firstCover);
        $this->get(route('home'))->assertOk()->assertSee('/storage/'.$firstCover)->assertDontSee('/storage/'.$league->logo_url);
        $this->get(route('news.show', $article))->assertOk()->assertSee('/storage/'.$firstCover);
        $this->get(route('news.edit', $article))->assertOk()->assertSee('/storage/'.$firstCover);
        $this->get(route('news.index'))->assertOk()->assertSee('/storage/'.$firstCover);

        $this->put(route('news.update', $article), [
            ...$payload, 'cover' => UploadedFile::fake()->image('grande.jpg')->size(25 * 1024 + 1),
        ])->assertSessionHasErrors('cover');

        $this->put(route('news.update', $article), $payload)->assertRedirect(route('news.index'));
        $this->assertSame($firstCover, $article->refresh()->cover_path);

        $this->put(route('news.update', $article), [
            ...$payload, 'cover' => UploadedFile::fake()->image('premiacion.png'),
        ])->assertRedirect(route('news.index'));
        $secondCover = $article->refresh()->cover_path;
        Storage::disk('public')->assertMissing($firstCover);
        Storage::disk('public')->assertExists($secondCover);

        $this->put(route('news.update', $article), [...$payload, 'remove_cover' => '1'])->assertRedirect(route('news.index'));
        Storage::disk('public')->assertMissing($secondCover);
        $this->assertNull($article->refresh()->cover_path);
        $this->get(route('news.show', $article))->assertOk()->assertSee('/storage/'.$league->logo_url);
        $this->get(route('news.index'))->assertOk()->assertDontSee('/storage/'.$league->logo_url);
    }
}

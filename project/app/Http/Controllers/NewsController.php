<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\NewsArticle;
use App\Models\Team;
use App\Models\Tournament;
use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class NewsController extends Controller
{
    public function home(Request $request): View
    {
        $cascade = $request->query('vista') === 'cascada';

        return view('home', [
            'cascade' => $cascade,
            'articles' => $this->publicArticles()->latest('published_at')->latest('id')
                ->paginate($cascade ? 20 : 8)->appends($cascade ? ['vista' => 'cascada'] : []),
        ]);
    }

    public function show(int $article): View
    {
        return view('news.show', ['article' => $this->publicArticles()->findOrFail($article)]);
    }

    public function index(Request $request): View
    {
        $search = mb_substr(trim($request->string('q')->toString()), 0, 160);
        $articles = NewsArticle::query()
            ->where('title', 'like', '%'.$search.'%')
            ->latest('updated_at')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('news.index', compact('articles', 'search'));
    }

    public function create(): View
    {
        return $this->form(new NewsArticle);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveArticle($request, new NewsArticle);

        return to_route('news.index')->with('status', 'Noticia guardada.');
    }

    public function edit(NewsArticle $article): View
    {
        return $this->form($article);
    }

    public function update(Request $request, NewsArticle $article): RedirectResponse
    {
        $this->saveArticle($request, $article);

        return to_route('news.index')->with('status', 'Noticia actualizada.');
    }

    public function destroy(NewsArticle $article): RedirectResponse
    {
        return $this->deleteArticles([$article->id]);
    }

    public function destroySelected(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], ['ids.required' => 'Selecciona al menos una noticia.']);

        return $this->deleteArticles($data['ids']);
    }

    private function deleteArticles(array $ids): RedirectResponse
    {
        [$deleted, $covers] = DB::transaction(function () use ($ids): array {
            $articles = NewsArticle::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id', 'cover_path']);
            $deleted = NewsArticle::query()->whereKey($articles->modelKeys())->delete();

            return [$deleted, $articles->pluck('cover_path')->filter()->all()];
        }, 3);

        Storage::disk('public')->delete($covers);

        return to_route('news.index')->with('status', match ($deleted) {
            0 => 'Las noticias seleccionadas ya no están disponibles.',
            1 => 'Noticia eliminada.',
            default => "{$deleted} noticias eliminadas.",
        });
    }

    private function publicArticles(): Builder
    {
        return NewsArticle::query()->published()->with(['league', 'tournament.league', 'team']);
    }

    private function form(NewsArticle $article): View
    {
        return view('news.form', [
            'article' => $article,
            'leagues' => League::query()->orderBy('name')->get(['id', 'name']),
            'tournaments' => Tournament::query()->orderBy('name')->get(['id', 'name', 'season']),
            'teams' => Team::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function saveArticle(Request $request, NewsArticle $article): void
    {
        $data = $this->validatedData($request);
        $cover = $request->file('cover');
        $newCover = $cover ? ImageUpload::store($cover, 'noticias') : null;

        try {
            $replacedCover = DB::transaction(function () use ($article, $data, $newCover): ?string {
                $current = $article->exists
                    ? NewsArticle::query()->lockForUpdate()->findOrFail($article->id)
                    : new NewsArticle;
                $previousCover = $current->cover_path;

                $current->fill(Arr::except($data, ['publish', 'cover', 'remove_cover']));

                if (array_key_exists('publish', $data)) {
                    $current->published_at = $data['publish'] ? ($current->published_at ?? now()) : null;
                }

                if ($newCover !== null || ! empty($data['remove_cover'])) {
                    $current->cover_path = $newCover;
                }

                $current->save();

                return $previousCover !== $current->cover_path ? $previousCover : null;
            }, 3);
        } catch (Throwable $exception) {
            if ($newCover !== null) {
                Storage::disk('public')->delete($newCover);
            }

            throw $exception;
        }

        if ($replacedCover !== null) {
            Storage::disk('public')->delete($replacedCover);
        }
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'league_id' => ['nullable', 'integer', 'exists:leagues,id'],
            'tournament_id' => ['nullable', 'integer', 'exists:tournaments,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'publish' => ['sometimes', 'required', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:'.(NewsArticle::MAX_COVER_MB * 1024)],
            'remove_cover' => ['sometimes', 'required', 'boolean'],
        ], [
            'title.required' => 'Escribe el título de la noticia.',
            'title.max' => 'El título puede tener hasta 160 caracteres.',
            'body.required' => 'Escribe el contenido de la noticia.',
            'body.max' => 'El contenido puede tener hasta 10 000 caracteres.',
            'league_id.exists' => 'Selecciona una liga que exista en el sistema.',
            'tournament_id.exists' => 'Selecciona un torneo que exista en el sistema.',
            'team_id.exists' => 'Selecciona un equipo que exista en el sistema.',
            'cover.image' => 'Selecciona un archivo de imagen válido.',
            'cover.mimes' => 'La imagen debe ser JPG, PNG, WEBP, GIF o BMP.',
            'cover.max' => 'La imagen principal puede pesar hasta '.NewsArticle::MAX_COVER_MB.' MB.',
        ]);
    }
}

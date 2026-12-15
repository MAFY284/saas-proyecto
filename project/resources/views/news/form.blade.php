@extends('layouts.crud')

@section('title', $article->exists ? 'Editar noticia' : 'Nueva noticia')
@section('module', $article->exists ? 'Editar noticia' : 'Nueva noticia')

@section('actions')
    <button type="submit" form="news-form" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">
        Guardar noticia
    </button>
    <a href="{{ route('news.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
        Cancelar
    </a>
@endsection

@section('content')
    @php
        $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-600 focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
        $sources = [
            'league_id' => ['Liga', $leagues],
            'tournament_id' => ['Torneo', $tournaments],
            'team_id' => ['Equipo', $teams],
        ];
    @endphp

    <form id="news-form" method="POST" enctype="multipart/form-data" action="{{ $article->exists ? route('news.update', $article) : route('news.store') }}" class="mx-auto max-w-6xl space-y-6">
        @csrf
        @if ($article->exists)
            @method('PUT')
        @endif

        <fieldset class="rounded-xl border border-gray-200 bg-gray-50 px-4 pb-4 sm:px-5">
            <legend class="px-1 text-sm font-semibold text-gray-800">Datos del sistema</legend>
            <div class="mt-2 grid gap-4 md:grid-cols-3">
                @foreach ($sources as $name => [$label, $records])
                    <div>
                        <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-gray-700">{{ $label }}</label>
                        <x-searchable-select
                            :name="$name"
                            :value="$article->{$name}"
                            :options="$records->map(fn ($record) => [
                                'value' => $record->id,
                                'label' => ($record->season ?? null) ? $record->name.' · '.$record->season : $record->name,
                            ])"
                            :placeholder="'Buscar '.mb_strtolower($label).' (opcional)'"
                        />
                        @error($name)
                            <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
        </fieldset>

        <div>
            <label for="title" class="mb-1.5 block text-sm font-semibold text-gray-700">Título</label>
            <input id="title" name="title" value="{{ old('title', $article->title) }}" maxlength="160" required class="{{ $fieldClass }}">
            @error('title')
                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <x-photo-upload
            name="cover"
            label="Imagen principal"
            :max-mb="\App\Models\NewsArticle::MAX_COVER_MB"
            :url="$article->mainImageUrl()"
            remove-name="remove_cover"
            :landscape="true"
        />

        <div>
            <label for="body" class="mb-1.5 block text-sm font-semibold text-gray-700">Contenido</label>
            <textarea id="body" name="body" rows="9" maxlength="10000" required class="{{ $fieldClass }}">{{ old('body', $article->body) }}</textarea>
            @error('body')
                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <input type="hidden" name="publish" value="0">
            <label class="inline-flex items-center gap-2 text-sm font-semibold text-gray-700">
                <input type="checkbox" name="publish" value="1" @checked(old('publish', $article->published_at !== null))>
                Publicar en el inicio
            </label>
            <p class="mt-1 text-sm text-gray-500">Con la casilla desmarcada, la noticia se guarda como borrador.</p>
            @error('publish')
                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>
    </form>
@endsection

@extends('layouts.crud')

@section('title', 'Administrar noticias')
@section('module', 'Noticias')

@php
    $canCreate = auth()->user()->canAccessAction('news', 'create');
    $canEdit = auth()->user()->canAccessAction('news', 'write');
    $canDelete = auth()->user()->canAccessAction('news', 'delete');
@endphp

@section('actions')
    @if ($canCreate)
        <a href="{{ route('news.create') }}" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">Nueva noticia</a>
    @endif
    <a href="{{ route('home') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Ver inicio</a>
@endsection

@if ($canDelete)
    @section('header-center')
        <div id="bulk-menu" class="relative hidden" hidden>
            <button type="button" id="bulk-menu-toggle" aria-expanded="false" aria-controls="bulk-menu-panel" aria-haspopup="true"
                class="inline-flex cursor-pointer items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                Acciones
            </button>
            <div id="bulk-menu-panel" class="absolute top-full left-0 z-30 mt-1 hidden w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
                <button type="submit" form="bulk-form" class="block w-full cursor-pointer px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50">Eliminar</button>
            </div>
        </div>
    @endsection
@endif

@section('header-search')
    <form action="{{ route('news.index') }}" method="GET" role="search" class="flex gap-2">
        <input type="search" name="q" value="{{ $search }}" maxlength="160" aria-label="Buscar por título" placeholder="Buscar por título" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <button type="submit" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold hover:bg-gray-50">Buscar</button>
    </form>
@endsection

@section('content')
    @if ($canDelete)
        <form id="bulk-form" method="POST" action="{{ route('news.destroy-selected') }}" data-news-delete data-confirm-message="¿Eliminar las noticias seleccionadas?">
            @csrf
            @method('DELETE')
        </form>
    @endif

    @error('ids')
        <p role="alert" class="mb-4 text-sm text-red-700">{{ $message }}</p>
    @enderror

    @if (session('status'))
        <p role="status" class="mb-4 rounded-lg bg-gray-100 px-4 py-3 text-sm text-gray-700">{{ session('status') }}</p>
    @endif

    <div class="overflow-x-auto rounded-xl border border-gray-200">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    @if ($canDelete)
                        <th scope="col" class="w-10 px-3 py-3">
                            <input id="select-all" type="checkbox" class="rounded border-gray-300" aria-label="Seleccionar todas las noticias de esta página">
                        </th>
                    @endif
                    <th scope="col" class="px-4 py-3">Título</th>
                    <th scope="col" class="px-4 py-3">Estado</th>
                    <th scope="col" class="px-4 py-3">Última edición</th>
                    <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($articles as $article)
                    <tr>
                        @if ($canDelete)
                            <td class="px-3 py-3">
                                <input form="bulk-form" type="checkbox" name="ids[]" value="{{ $article->id }}" class="row-check rounded border-gray-300" aria-label="Seleccionar {{ $article->title }}">
                            </td>
                        @endif
                        <td class="px-4 py-3 font-semibold text-gray-900">
                            <div class="flex items-center gap-3">
                                @if ($image = $article->mainImageUrl())
                                    <img src="{{ $image }}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-full object-cover">
                                @else
                                    <span aria-hidden="true" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-semibold text-white">
                                        {{ mb_strtoupper(mb_substr($article->title, 0, 1)) }}
                                    </span>
                                @endif
                                <span>{{ $article->title }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span @class(['inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium', 'bg-gray-900 text-white' => $article->published_at, 'bg-gray-100 text-gray-700' => ! $article->published_at])>
                                {{ $article->published_at ? 'Publicada' : 'Borrador' }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $article->updated_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-x-4 gap-y-2">
                                @if ($article->published_at)
                                    <a href="{{ route('news.show', $article) }}" class="font-medium text-gray-700 hover:underline">Ver</a>
                                @endif
                                @if ($canEdit)
                                    <a href="{{ route('news.edit', $article) }}" class="font-semibold text-blue-700 hover:underline">Editar</a>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('news.destroy', $article) }}" data-news-delete>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-red-700 hover:underline">Eliminar</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canDelete ? 5 : 4 }}" class="px-4 py-10 text-center text-gray-500">{{ $search === '' ? 'Todavía no hay noticias.' : 'No se encontraron noticias con ese título.' }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($articles->hasPages())
        <div class="mt-5">{{ $articles->links() }}</div>
    @endif
@endsection

@if ($canDelete)
    @include('layouts.partials.crud-bulk-scripts')
@endif

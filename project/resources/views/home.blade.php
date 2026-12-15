@extends('layouts.app')

@section('title', 'Noticias')
@section('body-class', 'h-dvh overflow-hidden [&>nav]:relative [&>nav]:z-20 [&>nav]:max-h-[45dvh] [&>nav]:shrink-0 [&>nav]:overflow-y-auto md:[&>nav]:max-h-none md:[&>nav]:overflow-visible [&>footer]:shrink-0')
@section('main-class', 'flex min-h-0 flex-1')
@section('container-class', 'mx-auto flex min-h-0 w-full max-w-[92rem] flex-col px-4 py-4 sm:px-7 sm:py-6')

@section('content')
    <section @unless ($cascade) data-news-carousel @endunless aria-labelledby="news-heading" class="flex min-h-0 flex-1 flex-col">
        <header class="mb-4 flex shrink-0 flex-wrap items-center justify-between gap-3">
            <h1 id="news-heading" class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl">Noticias</h1>
            <div class="relative flex items-center gap-3">
                @if ($cascade && $articles->isNotEmpty())
                    <details data-cascade-menu class="z-10 sm:relative">
                        <summary class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Elegir noticia</summary>
                        <ul class="absolute right-0 mt-2 max-h-[min(18rem,45dvh)] w-56 overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white p-2 shadow-lg sm:w-80">
                            @foreach ($articles as $article)
                                <li><a href="{{ route('news.show', $article) }}" class="block rounded-lg px-3 py-2 text-sm font-medium text-gray-800 hover:bg-gray-100">{{ $article->title }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                @if (! $cascade && $articles->count() > 1)
                    <div data-news-controls hidden class="items-center gap-2" aria-label="Controles del carrusel">
                        @php($controlClass = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600')
                        <button type="button" data-news-previous class="{{ $controlClass }}" aria-label="Noticia anterior">←</button>
                        <button type="button" data-news-next class="{{ $controlClass }}" aria-label="Noticia siguiente">→</button>
                    </div>
                @endif
                <nav aria-label="Vista de noticias" class="inline-flex rounded-lg border border-gray-300 bg-white p-1">
                    @php($viewClass = 'grid size-9 place-items-center rounded-md text-gray-700 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600 aria-[current=page]:bg-gray-900 aria-[current=page]:text-white')
                    <a href="{{ route('home') }}" aria-label="Vista Carrusel" title="Vista Carrusel" @unless ($cascade) aria-current="page" @endunless class="{{ $viewClass }}">
                        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <rect x="6.5" y="5.5" width="11" height="13" rx="2" /><path d="M3 8v8m18-8v8" />
                        </svg>
                    </a>
                    <a href="{{ route('home', ['vista' => 'cascada']) }}" aria-label="Vista Cascada" title="Vista Cascada" @if ($cascade) aria-current="page" @endif class="{{ $viewClass }}">
                        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
                            <rect x="4" y="4" width="6" height="10" rx="1" /><rect x="14" y="4" width="6" height="6" rx="1" /><rect x="4" y="17" width="6" height="3" rx="1" /><rect x="14" y="13" width="6" height="7" rx="1" />
                        </svg>
                    </a>
                </nav>
            </div>
        </header>

        @if ($articles->isEmpty())
            <div class="min-h-0 overflow-y-auto overscroll-contain rounded-2xl border border-gray-200 bg-white px-6 py-12 text-center shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">Aún no hay noticias publicadas</h2>
                @if (auth()->user()?->canAccessAction('news', 'create'))
                    <a href="{{ route('news.create') }}" class="mt-4 inline-flex rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">Nueva noticia</a>
                @endif
                @if ($articles->currentPage() > 1)
                    <a href="{{ route('home', $cascade ? ['vista' => 'cascada'] : []) }}" class="mt-4 block text-sm font-semibold text-blue-700 hover:underline">Volver a las noticias recientes</a>
                @endif
            </div>
        @elseif ($cascade)
            @include('news.cascade')
        @else
            <div class="grid min-h-0 items-start gap-5 overflow-y-auto overscroll-contain px-1 pb-1 lg:grid-cols-[minmax(0,7fr)_minmax(0,3fr)] lg:gap-6">
                <div id="noticia-destacada" data-news-stage class="min-w-0">
                    @foreach ($articles as $article)
                        <article data-news-slide @if (! $loop->first) hidden @endif class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                            <x-news-cover :article="$article" class="h-56 sm:h-72 xl:h-80" />
                            <div class="px-5 pt-5 pb-6 sm:p-8 lg:min-h-52">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600">
                                    @if ($article->sourceName())
                                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">{{ $article->sourceName() }}</span>
                                    @endif
                                    <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('d/m/Y') }}</time>
                                </div>
                                <h2 data-news-heading tabindex="-1" class="mt-3 break-words text-2xl leading-tight font-bold tracking-tight text-gray-900 sm:text-3xl xl:text-4xl">
                                    {{ $article->title }}
                                </h2>
                                <a href="{{ route('news.show', $article) }}" class="mt-5 inline-flex rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">Leer noticia <span class="ml-2" aria-hidden="true">→</span></a>
                            </div>
                        </article>
                    @endforeach
                </div>

                <aside aria-labelledby="news-list-heading" class="min-w-0 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h2 id="news-list-heading" class="font-semibold text-gray-900">Noticias recientes</h2>
                    </div>
                    <ul class="max-h-[28rem] space-y-2 overflow-y-auto p-3 lg:min-h-32">
                        @foreach ($articles as $article)
                            <li>
                                <a
                                    href="{{ route('news.show', $article) }}"
                                    data-news-select="{{ $loop->index }}"
                                    @if ($loop->first) aria-current="true" @endif
                                    class="flex items-center gap-3 rounded-xl border border-transparent p-2 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-blue-600 aria-[current=true]:border-gray-300 aria-[current=true]:bg-gray-50"
                                >
                                    <x-news-cover :article="$article" compact />
                                    <span class="min-w-0">
                                        <span class="line-clamp-2 break-words text-sm leading-snug font-semibold text-gray-900">{{ $article->title }}</span>
                                        <time datetime="{{ $article->published_at->toDateString() }}" class="mt-1 block text-xs text-gray-600">{{ $article->published_at->format('d/m/Y') }}</time>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($articles->hasPages())
                        <nav aria-label="Páginas de noticias" class="flex items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 text-sm">
                            <span>Pág. {{ $articles->currentPage() }} de {{ $articles->lastPage() }}</span>
                            <div class="flex gap-3 font-semibold text-blue-700">
                                @if ($articles->previousPageUrl())
                                    <a href="{{ $articles->previousPageUrl() }}" class="hover:underline">Anterior</a>
                                @endif
                                @if ($articles->nextPageUrl())
                                    <a href="{{ $articles->nextPageUrl() }}" class="hover:underline">Siguiente</a>
                                @endif
                            </div>
                        </nav>
                    @endif
                </aside>
            </div>
        @endif
    </section>
@endsection

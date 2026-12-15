@extends('layouts.app')

@section('title', $article->title)
@section('main-class', 'flex-1')
@section('container-class', 'mx-auto w-full max-w-5xl px-4 py-8 sm:px-7 lg:py-10')

@section('content')
    <a href="{{ route('home') }}" class="mb-5 inline-flex text-sm font-semibold text-gray-700 hover:underline"><span class="mr-2" aria-hidden="true">←</span> Volver a noticias</a>
    <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <x-news-cover :article="$article" class="h-56 sm:h-72" />
        <div class="px-5 py-6 sm:px-10 sm:py-8">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600">
                @if ($article->sourceName())
                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">{{ $article->sourceName() }}</span>
                @endif
                <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('d/m/Y') }}</time>
            </div>
            <h1 class="mt-3 break-words text-3xl leading-tight font-bold tracking-tight text-gray-900 sm:text-4xl">{{ $article->title }}</h1>
            <p class="mt-5 max-w-3xl break-words whitespace-pre-wrap leading-relaxed text-gray-700">{{ $article->body }}</p>
        </div>
    </article>
@endsection

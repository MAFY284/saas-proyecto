@props(['article', 'compact' => false, 'lazy' => false])

@php
    $cover = $article->coverUrl();
    $hasMainImage = $article->cover_path !== null;
    $label = $article->team?->name ?? $article->sourceName() ?? $article->title;
    $initials = collect(preg_split('/\s+/u', trim($label), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
@endphp

<div {{ $attributes->class(['relative isolate grid shrink-0 place-items-center overflow-hidden bg-gray-100', 'h-14 w-14 rounded-lg' => $compact, 'min-h-48' => ! $compact && ! $lazy]) }} aria-hidden="true">
    @if (! $compact && ! $hasMainImage)
        <div class="pointer-events-none absolute -right-12 aspect-square w-2/3 rounded-full border-[2rem] border-white/55"></div>
        <div class="pointer-events-none absolute -bottom-20 -left-12 aspect-square w-2/5 rounded-full border-[1.5rem] border-white/40"></div>
    @endif
    @if ($cover)
        <img src="{{ $cover }}" alt="" loading="{{ $compact || $lazy ? 'lazy' : 'eager' }}" @class([
            'absolute inset-0 h-full w-full object-cover' => $hasMainImage,
            'relative object-contain' => ! $hasMainImage,
            'h-10 w-10' => $compact && ! $hasMainImage,
            'h-36 w-36 sm:h-44 sm:w-44' => ! $compact && ! $lazy && ! $hasMainImage,
            'h-24 w-24 max-w-full' => $lazy && ! $hasMainImage,
        ])>
    @else
        <span @class(['relative font-bold text-gray-500', 'text-xs' => $compact, 'text-5xl tracking-tight sm:text-7xl' => ! $compact])>{{ $initials }}</span>
    @endif
</div>

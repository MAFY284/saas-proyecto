<div data-news-cascade class="flex min-h-0 flex-1 flex-col">
    <div tabindex="0" role="region" aria-label="Noticias en cascada" data-cascade-viewport class="news-cascade-viewport min-h-0 flex-1 overflow-y-auto overscroll-contain px-1 focus-visible:outline-2 focus-visible:outline-blue-600">
        <div data-cascade-content>
            @foreach ($articles as $article)
                <article>
                    <a href="{{ route('news.show', $article) }}" class="group block overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-blue-600">
                        <x-news-cover :article="$article" :lazy="true" class="{{ ['aspect-[4/3]', 'aspect-square', 'aspect-[5/6]'][$loop->index % 3] }}" />
                        <div class="px-4 pt-3 pb-4">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600">
                                @if ($article->sourceName())
                                    <span class="font-semibold text-gray-700">{{ $article->sourceName() }}</span>
                                @endif
                                <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('d/m/Y') }}</time>
                            </div>
                            <h2 class="mt-2 break-words text-base leading-tight font-bold text-gray-900 group-hover:underline">{{ $article->title }}</h2>
                        </div>
                    </a>
                </article>
            @endforeach
        </div>
    </div>

    @if ($articles->hasPages())
        <div class="mt-3 shrink-0">{{ $articles->links() }}</div>
    @endif
</div>

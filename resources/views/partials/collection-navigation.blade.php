@php
    $headingLevel = max(2, min(6, (int) $headingLevel));
    $headingTag = 'h' . $headingLevel;
@endphp

<section class="space-y-4">
    <{{ $headingTag }} class="text-2xl font-semibold text-slate-950 dark:text-slate-50">{{ $collection['title'] }}</{{ $headingTag }}>
    @if ($collection['description'] !== null)
        <p class="leading-7 text-slate-600 dark:text-slate-400">{{ $collection['description'] }}</p>
    @endif

    @if ($collection['articles'] !== [])
        <ul class="list-disc space-y-3 ps-6">
            @foreach ($collection['articles'] as $article)
                <li>
                    <a class="font-medium text-primary underline underline-offset-4 hover:no-underline" href="{{ $article['publicPath'] }}">
                        {{ $article['title'] }}
                    </a>
                    @if ($article['summary'] !== null)
                        <p class="leading-7 text-slate-600 dark:text-slate-400">{{ $article['summary'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @foreach ($collection['children'] as $childCollection)
        @include('capell-knowledge-base::partials.collection-navigation', [
            'collection' => $childCollection,
            'headingLevel' => $headingLevel + 1,
        ])
    @endforeach
</section>

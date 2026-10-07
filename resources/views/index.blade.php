<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    />
    <title>
        {{ __('capell-knowledge-base::generic.frontend.index_title') }}
    </title>
    {!! $resources->headHtml !!}
</head>
<body
    class="min-h-screen bg-white text-slate-700 dark:bg-slate-950 dark:text-slate-300"
>
    <main class="mx-auto max-w-5xl space-y-8 px-6 py-12">
        <h1
            class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-slate-50 sm:text-4xl"
        >
            {{ __('capell-knowledge-base::generic.frontend.index_title') }}
        </h1>

        @forelse ($navigation as $collection)
            @include('capell-knowledge-base::partials.collection-navigation', [
                'collection' => $collection,
                'headingLevel' => 2,
            ])
        @empty
            <p class="leading-7">{{ __('capell-knowledge-base::generic.frontend.no_articles') }}</p>
        @endforelse
    </main>
    {!! $resources->bodyEndHtml !!}
</body>
</html>

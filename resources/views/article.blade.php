<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    />
    <title>{{ $article->title }}</title>
    @if (filled($article->summary))
        <meta
            name="description"
            content="{{ $article->summary }}"
        />
    @endif

    {!! $resources->headHtml !!}
    <style>
        #knowledge-base-feedback-sent:not(:target) { display: none; }
    </style>
</head>
<body
    class="min-h-screen bg-white text-slate-700 dark:bg-slate-950 dark:text-slate-300"
>
    <main class="mx-auto max-w-5xl space-y-10 px-6 py-12">
        <nav
            class="flex flex-wrap items-center gap-2 text-sm text-slate-600 dark:text-slate-400"
            aria-label="{{ __('capell-knowledge-base::generic.frontend.breadcrumbs') }}"
        >
            <a
                class="text-primary underline underline-offset-4 hover:no-underline"
                href="{{ route('capell-knowledge-base.index') }}"
            >
                {{ __('capell-knowledge-base::generic.frontend.index_title') }}
            </a>
            <span aria-hidden="true">/</span>
            <span>{{ $article->collectionTitle }}</span>
        </nav>

        <article class="space-y-6">
            <h1
                class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-slate-50 sm:text-4xl"
            >
                {{ $article->title }}
            </h1>
            @if ($article->summary !== null)
                <p class="leading-7">{{ $article->summary }}</p>
            @endif

            <div
                class="space-y-5 leading-8 [&_h1]:text-3xl [&_h2]:text-2xl [&_h3]:text-xl [&_h4]:text-lg [&_h5]:text-base [&_h6]:text-base [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_h4]:font-semibold [&_h5]:font-semibold [&_h6]:font-semibold [&_h1]:text-slate-950 [&_h2]:text-slate-950 [&_h3]:text-slate-950 [&_h4]:text-slate-950 [&_h5]:text-slate-950 [&_h6]:text-slate-950 dark:[&_h1]:text-slate-50 dark:[&_h2]:text-slate-50 dark:[&_h3]:text-slate-50 dark:[&_h4]:text-slate-50 dark:[&_h5]:text-slate-50 dark:[&_h6]:text-slate-50 [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:ps-6 [&_ol]:ps-6 [&_li]:my-2 [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-4 [&_blockquote]:border-s-4 [&_blockquote]:border-slate-300 [&_blockquote]:ps-4 [&_blockquote]:italic [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-slate-100 [&_pre]:p-4 dark:[&_pre]:bg-slate-900 [&_code]:font-mono [&_img]:max-w-full [&_hr]:border-slate-200 dark:[&_hr]:border-slate-800"
            >
                {{ $article->body }}
            </div>
        </article>

        <section
            class="space-y-4 border-t border-slate-200 pt-8 dark:border-slate-800"
        >
            <h2
                class="text-2xl font-semibold text-slate-950 dark:text-slate-50"
            >
                {{ __('capell-knowledge-base::generic.frontend.feedback_title') }}
            </h2>

            <p
                id="knowledge-base-feedback-sent"
                class="leading-7"
                role="status"
            >
                {{ __('capell-knowledge-base::generic.frontend.feedback_submitted') }}
            </p>

            @if ($article->feedbackCount > 0 && $article->helpfulFeedbackPercentage !== null)
                <p class="leading-7">
                    {{
                        __('capell-knowledge-base::generic.frontend.feedback_summary', [
                            'percentage' => $article->helpfulFeedbackPercentage,
                            'count' => $article->feedbackCount,
                        ])
                    }}
                </p>
            @endif

            <form
                class="space-y-4"
                method="POST"
                action="{{ route('capell-knowledge-base.article.feedback', ['collectionSlug' => $article->collectionSlug, 'articleSlug' => $article->slug]) }}"
            >
                <label class="block space-y-2 font-medium">
                    {{ __('capell-knowledge-base::generic.frontend.feedback_comment') }}
                    <textarea
                        class="block w-full rounded-lg border border-slate-300 bg-white p-3 text-slate-900 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                        name="comment"
                        rows="3"
                    ></textarea>
                </label>
                <button
                    class="rounded-lg border border-slate-300 px-4 py-2 font-medium hover:bg-slate-100 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:hover:bg-slate-800"
                    type="submit"
                    name="helpful"
                    value="1"
                >
                    {{ __('capell-knowledge-base::generic.frontend.feedback_helpful') }}
                </button>
                <button
                    class="rounded-lg border border-slate-300 px-4 py-2 font-medium hover:bg-slate-100 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:hover:bg-slate-800"
                    type="submit"
                    name="helpful"
                    value="0"
                >
                    {{ __('capell-knowledge-base::generic.frontend.feedback_not_helpful') }}
                </button>
            </form>
        </section>

        @if ($article->relatedArticles !== [])
            <aside class="space-y-4">
                <h2
                    class="text-2xl font-semibold text-slate-950 dark:text-slate-50"
                >
                    {{ __('capell-knowledge-base::generic.frontend.related_articles') }}
                </h2>
                <ul class="list-disc space-y-2 ps-6">
                    @foreach ($article->relatedArticles as $relatedArticle)
                        <li>
                            <a
                                class="text-primary underline underline-offset-4 hover:no-underline"
                                href="{{ $relatedArticle->publicPath }}"
                            >
                                {{ $relatedArticle->title }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </aside>
        @endif
    </main>
    {!! $resources->bodyEndHtml !!}
</body>
</html>

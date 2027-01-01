<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\Core\Support\PublicRead\PublicReadProjectionHeaders;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Support\KnowledgeBasePublicPath;
use Capell\KnowledgeBase\Support\OldArticleAddresses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShowKnowledgeBaseArticleController
{
    public function __invoke(Request $request, string $collectionSlug, string $articleSlug): Response|RedirectResponse
    {
        $article = FindPublicKnowledgeBaseArticleAction::run($collectionSlug, $articleSlug);

        if ($article === null) {
            return $this->redirectFromOldAddress($request, $collectionSlug, $articleSlug);
        }

        // Some databases find an article by another spelling of its address. Each article is shown at one address only.
        if ($article->slug !== $articleSlug || $article->collection?->slug !== $collectionSlug) {
            return $this->redirectTo($article, $request);
        }

        $articleData = BuildPublicKnowledgeBaseArticleDataAction::run($article);

        abort_if($articleData === null, 404);

        return $this->cacheable(response()->view('capell-knowledge-base::article', [
            'article' => $articleData,
            'resources' => BuildKnowledgeBaseFrontendResourcesAction::run($request),
        ]), $request);
    }

    private function redirectFromOldAddress(Request $request, string $collectionSlug, string $articleSlug): RedirectResponse
    {
        $moved = OldArticleAddresses::articleAt($collectionSlug, $articleSlug);

        // Only to an article that visitors can read at its present address. Otherwise there is nothing here.
        abort_if($moved?->collection === null || FindPublicKnowledgeBaseArticleAction::run($moved->collection->slug, $moved->slug) === null, 404);

        return $this->redirectTo($moved, $request);
    }

    private function redirectTo(KnowledgeBaseArticle $article, Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        // A browser keeps a 301 for good unless told to ask again, and would go round in a circle once an address is changed back.
        return redirect(KnowledgeBasePublicPath::forArticle($article) . ($query === null ? '' : '?' . $query), 301, ['Cache-Control' => PublicReadProjectionHeaders::cacheControl()]);
    }

    private function cacheable(Response $response, Request $request): Response
    {
        // Revalidate on every request: an article unpublished or gated after publication must not outlive a shared cache copy.
        return PublicReadProjectionHeaders::apply($response, $request, (string) $response->getContent());
    }
}

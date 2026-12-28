<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\Core\Support\PublicRead\PublicReadProjectionHeaders;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Support\KnowledgeBasePublicPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShowKnowledgeBaseArticleController
{
    public function __invoke(Request $request, string $collectionSlug, string $articleSlug): Response|RedirectResponse
    {
        $article = FindPublicKnowledgeBaseArticleAction::run($collectionSlug, $articleSlug);

        abort_if($article === null, 404);

        // Some databases find an article by another spelling of its address. Each article is shown at one address only.
        if ($article->slug !== $articleSlug || $article->collection?->slug !== $collectionSlug) {
            $query = $request->getQueryString();

            return redirect(KnowledgeBasePublicPath::forArticle($article) . ($query === null ? '' : '?' . $query), 301);
        }

        $articleData = BuildPublicKnowledgeBaseArticleDataAction::run($article);

        abort_if($articleData === null, 404);

        return $this->cacheable(response()->view('capell-knowledge-base::article', [
            'article' => $articleData,
            'resources' => BuildKnowledgeBaseFrontendResourcesAction::run($request),
        ]), $request);
    }

    private function cacheable(Response $response, Request $request): Response
    {
        // Revalidate on every request: an article unpublished or gated after publication must not outlive a shared cache copy.
        return PublicReadProjectionHeaders::apply($response, $request, (string) $response->getContent());
    }
}

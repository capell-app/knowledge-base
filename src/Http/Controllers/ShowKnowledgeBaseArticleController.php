<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\Core\Support\PublicRead\PublicReadProjectionHeaders;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShowKnowledgeBaseArticleController
{
    public function __invoke(Request $request, string $collectionSlug, string $articleSlug): Response
    {
        $article = FindPublicKnowledgeBaseArticleAction::run($collectionSlug, $articleSlug);

        abort_if($article === null, 404);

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

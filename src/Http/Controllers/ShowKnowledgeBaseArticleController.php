<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Illuminate\Http\Response;

final class ShowKnowledgeBaseArticleController
{
    public function __invoke(string $collectionSlug, string $articleSlug): Response
    {
        $article = FindPublicKnowledgeBaseArticleAction::run($collectionSlug, $articleSlug);

        abort_if($article === null, 404);

        $articleData = BuildPublicKnowledgeBaseArticleDataAction::run($article);

        abort_if($articleData === null, 404);

        return $this->cacheable(response()->view('capell-knowledge-base::article', [
            'article' => $articleData,
            'resources' => BuildKnowledgeBaseFrontendResourcesAction::run(request()),
        ]));
    }

    private function cacheable(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'public, max-age=300, stale-while-revalidate=300');

        return $response;
    }
}

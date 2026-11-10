<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\Core\Support\PublicRead\PublicReadProjectionHeaders;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseNavigationAction;
use Capell\KnowledgeBase\Data\PublicKnowledgeBaseNavigationItemData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShowKnowledgeBaseIndexController
{
    public function __invoke(Request $request): Response
    {
        $navigation = BuildPublicKnowledgeBaseNavigationAction::run()
            ->map(static fn (PublicKnowledgeBaseNavigationItemData $item): array => $item->toArray())
            ->all();

        return $this->cacheable(response()->view('capell-knowledge-base::index', [
            'navigation' => $navigation,
            'resources' => BuildKnowledgeBaseFrontendResourcesAction::run($request),
        ]), $request);
    }

    private function cacheable(Response $response, Request $request): Response
    {
        // Revalidate on every request: an article unpublished or gated after publication must not outlive a shared cache copy.
        return PublicReadProjectionHeaders::apply($response, $request, (string) $response->getContent());
    }
}

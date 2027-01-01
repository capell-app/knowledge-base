<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\KnowledgeBaseArticleAvailabilityData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Support\KnowledgeBasePublicPath;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class BuildKnowledgeBaseArticleAvailabilityAction
{
    use AsFake;
    use AsObject;

    public function handle(KnowledgeBaseArticle $article): KnowledgeBaseArticleAvailabilityData
    {
        if ($article->trashed()) {
            return new KnowledgeBaseArticleAvailabilityData('deleted');
        }

        $article->loadMissing(['collection', 'currentVersion']);

        if ($article->status !== KnowledgeBaseArticleStatus::Published) {
            return new KnowledgeBaseArticleAvailabilityData($article->status->value);
        }

        if (! $article->collection?->is_public) {
            return new KnowledgeBaseArticleAvailabilityData('private_collection');
        }

        if ($article->currentVersion === null) {
            return new KnowledgeBaseArticleAvailabilityData('missing_version');
        }

        if (config('capell-knowledge-base.public_routes_enabled', true) !== true) {
            return new KnowledgeBaseArticleAvailabilityData('routes_disabled');
        }

        return new KnowledgeBaseArticleAvailabilityData('public', KnowledgeBasePublicPath::forArticle($article));
    }
}

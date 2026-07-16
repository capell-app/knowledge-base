<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static KnowledgeBaseArticle|null run(string $collectionSlug, string $articleSlug)
 */
final class FindPublicKnowledgeBaseArticleAction
{
    use AsFake;
    use AsObject;

    public function handle(string $collectionSlug, string $articleSlug): ?KnowledgeBaseArticle
    {
        /** @var KnowledgeBaseArticle|null $article */
        $article = KnowledgeBaseArticle::query()
            ->where('slug', $articleSlug)
            ->where('status', KnowledgeBaseArticleStatus::Published->value)
            ->whereHas('collection', static function (Builder $query) use ($collectionSlug): void {
                $query
                    ->where('slug', $collectionSlug)
                    ->where('is_public', true);
            })
            ->with([
                'collection',
                'currentVersion',
                'relatedArticleLinks.relatedArticle.collection',
                'relatedArticleLinks.relatedArticle.currentVersion',
            ])
            ->first();

        return $article;
    }
}

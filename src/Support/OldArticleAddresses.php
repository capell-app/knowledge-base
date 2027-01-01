<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support;

use Capell\Core\Support\TableName;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the addresses at which visitors could read an article. Each is stored against the article, not against the
 * address that came next, so an old address leads to the present one in one step however often it changed since.
 */
final class OldArticleAddresses
{
    /** Call before an article is saved: its address so far is kept if it is changing and a visitor could read it. */
    public static function keepBeforeArticleMoves(KnowledgeBaseArticle $article): void
    {
        if (! $article->isDirty(['slug', 'collection_id']) || $article->getOriginal('status') !== KnowledgeBaseArticleStatus::Published) {
            return;
        }

        $collection = KnowledgeBaseCollection::query()->find($article->getOriginal('collection_id'));

        if ($collection instanceof KnowledgeBaseCollection && $collection->is_public) {
            self::keep($collection->slug, self::text($article->getRawOriginal('slug')), $article->id);
        }
    }

    /** Call before a collection is saved: a new address of its own changes that of every article in it. */
    public static function keepBeforeCollectionMoves(KnowledgeBaseCollection $collection): void
    {
        if (! $collection->isDirty('slug') || ! (bool) $collection->getOriginal('is_public')) {
            return;
        }

        $collection->articles()
            ->where('status', KnowledgeBaseArticleStatus::Published->value)
            ->each(static function (KnowledgeBaseArticle $article) use ($collection): void {
                self::keep(self::text($collection->getRawOriginal('slug')), $article->slug, $article->id);
            });
    }

    /** An address that an article has now stops leading anywhere else. */
    public static function release(KnowledgeBaseCollection $collection, KnowledgeBaseArticle ...$articles): void
    {
        self::query()
            ->where('collection_slug', $collection->slug)
            ->whereIn('article_slug', array_map(static fn (KnowledgeBaseArticle $article): string => $article->slug, $articles))
            ->delete();
    }

    public static function articleAt(string $collectionSlug, string $articleSlug): ?KnowledgeBaseArticle
    {
        $id = self::query()->where('collection_slug', $collectionSlug)->where('article_slug', $articleSlug)->value('article_id');

        return is_numeric($id) ? KnowledgeBaseArticle::query()->with('collection')->whereKey((int) $id)->first() : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function keep(string $collectionSlug, string $articleSlug, int $articleId): void
    {
        self::query()->updateOrInsert(
            ['collection_slug' => $collectionSlug, 'article_slug' => $articleSlug],
            ['article_id' => $articleId, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private static function query(): Builder
    {
        return DB::table(TableName::resolve('knowledge_base_old_addresses'));
    }
}

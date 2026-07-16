<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\PublicKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Support\KnowledgeBasePublicPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static PublicKnowledgeBaseArticleData|null run(KnowledgeBaseArticle $article)
 */
final class BuildPublicKnowledgeBaseArticleDataAction
{
    use AsFake;
    use AsObject;

    public function handle(KnowledgeBaseArticle $article): ?PublicKnowledgeBaseArticleData
    {
        $collection = $this->loadedRelation($article, 'collection');
        $currentVersion = $this->loadedRelation($article, 'currentVersion');

        if (! $collection instanceof KnowledgeBaseCollection || ! $currentVersion instanceof KnowledgeBaseArticleVersion) {
            return null;
        }

        if (! $article->status->isPubliclyVisible() || ! $collection->is_public) {
            return null;
        }

        $feedbackSummary = BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article);

        return new PublicKnowledgeBaseArticleData(
            title: $currentVersion->title,
            slug: $article->slug,
            collectionTitle: $collection->title,
            collectionSlug: $collection->slug,
            publicPath: KnowledgeBasePublicPath::forArticle($article),
            summary: $currentVersion->summary,
            body: SanitizeKnowledgeBaseArticleHtmlAction::run($currentVersion->body),
            version: $currentVersion->version,
            lastModified: $currentVersion->published_at ?? $article->published_at,
            feedbackCount: $feedbackSummary->feedbackCount,
            helpfulFeedbackCount: $feedbackSummary->helpfulFeedbackCount,
            helpfulFeedbackPercentage: $feedbackSummary->helpfulFeedbackPercentage(),
            relatedArticles: $this->relatedArticles($article),
        );
    }

    /**
     * @return list<PublicKnowledgeBaseArticleData>
     */
    private function relatedArticles(KnowledgeBaseArticle $article): array
    {
        $relatedArticleLinks = $this->loadedRelation($article, 'relatedArticleLinks');

        if (! $relatedArticleLinks instanceof Collection) {
            return [];
        }

        return array_values($relatedArticleLinks
            ->sortBy('sort_order')
            ->map(function (mixed $relatedArticleLink): ?PublicKnowledgeBaseArticleData {
                if (! $relatedArticleLink instanceof KnowledgeBaseRelatedArticle) {
                    return null;
                }
                $relatedArticle = $this->loadedRelation($relatedArticleLink, 'relatedArticle');

                if (! $relatedArticle instanceof KnowledgeBaseArticle) {
                    return null;
                }

                $collection = $this->loadedRelation($relatedArticle, 'collection');
                $currentVersion = $this->loadedRelation($relatedArticle, 'currentVersion');

                if ($relatedArticle->status !== KnowledgeBaseArticleStatus::Published || ! $currentVersion instanceof KnowledgeBaseArticleVersion) {
                    return null;
                }

                if (! $collection instanceof KnowledgeBaseCollection || ! $collection->is_public) {
                    return null;
                }

                return new PublicKnowledgeBaseArticleData(
                    title: $currentVersion->title,
                    slug: $relatedArticle->slug,
                    collectionTitle: $collection->title,
                    collectionSlug: $collection->slug,
                    publicPath: KnowledgeBasePublicPath::forArticle($relatedArticle),
                    summary: $currentVersion->summary,
                    body: SanitizeKnowledgeBaseArticleHtmlAction::run(''),
                    version: $currentVersion->version,
                    lastModified: $currentVersion->published_at ?? $relatedArticle->published_at,
                    relatedArticles: [],
                );
            })
            ->filter(static fn (?PublicKnowledgeBaseArticleData $articleData): bool => $articleData instanceof PublicKnowledgeBaseArticleData)
            ->values()
            ->all());
    }

    private function loadedRelation(Model $model, string $relation): mixed
    {
        return $model->relationLoaded($relation) ? $model->getRelation($relation) : null;
    }
}

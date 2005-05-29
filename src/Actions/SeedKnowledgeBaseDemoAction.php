<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleVersionData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Data\SeedKnowledgeBaseDemoData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Enums\KnowledgeBaseRelatedArticleType;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Support\KnowledgeBaseArticleFeedbackIdentity;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static void run(SeedKnowledgeBaseDemoData $data)
 */
final class SeedKnowledgeBaseDemoAction
{
    use AsFake;
    use AsObject;

    public function handle(SeedKnowledgeBaseDemoData $data): void
    {
        DB::transaction(function () use ($data): void {
            $gettingStarted = $this->collection(
                title: 'Getting Started',
                slug: 'getting-started',
                description: 'Install, configure, and launch Capell with confidence.',
                sortOrder: 10,
                force: $data->force,
            );
            $operations = $this->collection(
                title: 'Operations',
                slug: 'operations',
                description: 'Keep your Capell site healthy after launch.',
                sortOrder: 20,
                force: $data->force,
            );

            $installingCapell = $this->article(
                collection: $gettingStarted,
                title: 'Installing Capell',
                slug: 'installing-capell',
                summary: 'Prepare the environment, install Capell, and verify the first admin login.',
                body: '<h2>Before you start</h2><p>Confirm PHP, database, queue, and storage requirements before installing Capell.</p><h2>Install</h2><p>Run the installer, create the first admin account, and open the admin dashboard.</p>',
                searchWeight: 100,
                force: $data->force,
            );
            $cacheChecklist = $this->article(
                collection: $operations,
                title: 'Cache checklist',
                slug: 'cache-checklist',
                summary: 'Review the cache, queue, and invalidation checks that keep public pages fresh.',
                body: '<h2>Review cache health</h2><p>Check frontend cache tags, queue workers, and model-event invalidation before launch.</p>',
                searchWeight: 80,
                force: $data->force,
            );

            RelateKnowledgeBaseArticlesAction::run(
                article: $installingCapell,
                relatedArticle: $cacheChecklist,
                relationType: KnowledgeBaseRelatedArticleType::NextStep,
                sortOrder: 10,
            );

            $feedbackVersion = $this->demoFeedbackVersion($installingCapell);
            $this->reconcileDemoFeedback($installingCapell, $feedbackVersion);

            RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
                article: $installingCapell,
                helpful: true,
                articleVersion: $feedbackVersion,
                comment: 'Clear installation checklist.',
                visitorIdentifier: 'knowledge-base-demo-positive',
                userAgent: 'Capell Knowledge Base Demo',
            ));
            RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
                article: $installingCapell,
                helpful: false,
                articleVersion: $feedbackVersion,
                comment: 'Add deployment screenshots.',
                visitorIdentifier: 'knowledge-base-demo-negative',
                userAgent: 'Capell Knowledge Base Demo',
            ));
        });
    }

    private function collection(
        string $title,
        string $slug,
        string $description,
        int $sortOrder,
        bool $force,
    ): KnowledgeBaseCollection {
        $collection = KnowledgeBaseCollection::query()->where('slug', $slug)->first();

        if ($collection instanceof KnowledgeBaseCollection) {
            if ($force) {
                $collection->forceFill([
                    'parent_id' => null,
                    'key' => $slug,
                    'title' => $title,
                    'description' => $description,
                    'sort_order' => $sortOrder,
                    'is_public' => true,
                ])->save();
            }

            return $collection;
        }

        return CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
            title: $title,
            slug: $slug,
            key: $slug,
            description: $description,
            sortOrder: $sortOrder,
            isPublic: true,
        ));
    }

    private function article(
        KnowledgeBaseCollection $collection,
        string $title,
        string $slug,
        string $summary,
        string $body,
        int $searchWeight,
        bool $force,
    ): KnowledgeBaseArticle {
        $article = KnowledgeBaseArticle::query()
            ->whereBelongsTo($collection, 'collection')
            ->where('slug', $slug)
            ->first();

        if ($article instanceof KnowledgeBaseArticle) {
            if (! $force) {
                return $article;
            }

            $article->forceFill([
                'title' => $title,
                'summary' => $summary,
                'status' => KnowledgeBaseArticleStatus::Published,
                'search_weight' => $searchWeight,
                'is_ai_readable' => true,
                'published_at' => $article->published_at ?? now(),
            ])->save();

            $version = $article->currentVersion()->first()
                ?? $article->versions()->where('version', 'v1')->first();

            if (! $version instanceof KnowledgeBaseArticleVersion) {
                $version = CreateKnowledgeBaseArticleVersionAction::run(new CreateKnowledgeBaseArticleVersionData(
                    article: $article,
                    version: 'v1',
                    title: $title,
                    body: $body,
                    summary: $summary,
                ));
            }

            $version->forceFill([
                'title' => $title,
                'summary' => $summary,
                'body' => $body,
                'published_at' => $version->published_at ?? now(),
            ])->save();

            if ($article->current_version_id !== $version->getKey()) {
                $article->forceFill(['current_version_id' => $version->getKey()])->save();
            }

            return $article->refresh()->load(['collection', 'currentVersion']);
        }

        return CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
            collection: $collection,
            title: $title,
            body: $body,
            slug: $slug,
            summary: $summary,
            status: KnowledgeBaseArticleStatus::Published,
            searchWeight: $searchWeight,
        ));
    }

    private function demoFeedbackVersion(KnowledgeBaseArticle $article): ?KnowledgeBaseArticleVersion
    {
        return $article->versions()->where('version', 'v1')->first()
            ?? $article->currentVersion()->first();
    }

    private function reconcileDemoFeedback(
        KnowledgeBaseArticle $article,
        ?KnowledgeBaseArticleVersion $version,
    ): void {
        $versionId = $version instanceof KnowledgeBaseArticleVersion
            ? $this->integerModelKey($version->getKey())
            : null;

        foreach (['knowledge-base-demo-positive', 'knowledge-base-demo-negative'] as $visitorIdentifier) {
            $visitorHash = KnowledgeBaseArticleFeedbackIdentity::visitorHash($visitorIdentifier);

            if ($visitorHash === null) {
                continue;
            }

            $matchingFeedback = KnowledgeBaseArticleFeedback::query()
                ->whereBelongsTo($article, 'article')
                ->where('visitor_hash', $visitorHash)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $feedback = $matchingFeedback->first();

            if (! $feedback instanceof KnowledgeBaseArticleFeedback) {
                continue;
            }

            // Deleted versions leave stale keys: remove duplicates before the survivor claims their key.
            foreach ($matchingFeedback->skip(1) as $duplicate) {
                $duplicate->delete();
            }

            $feedback->forceFill([
                'article_version_id' => $versionId,
                'deduplication_key' => KnowledgeBaseArticleFeedbackIdentity::deduplicationKey(
                    $this->integerModelKey($article->getKey()),
                    $versionId,
                    $visitorHash,
                ),
            ])->save();
        }
    }

    private function integerModelKey(mixed $key): int
    {
        if (is_int($key) || (is_string($key) && ctype_digit($key))) {
            return (int) $key;
        }

        throw new LogicException('Knowledge base demo requires an integer model key.');
    }
}

<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseDemoAction;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Data\SeedKnowledgeBaseDemoData;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

uses(KnowledgeBaseTestCase::class);

it('rolls back all demo writes when a late feedback write fails', function (): void {
    $triggered = false;

    DB::listen(function (QueryExecuted $query) use (&$triggered): void {
        $sql = strtolower($query->sql);

        if (! $triggered
            && str_contains($sql, 'knowledge_base_article_feedback')
            && str_starts_with(ltrim($sql), 'insert')) {
            $triggered = true;

            throw new RuntimeException('Synthetic late demo feedback failure.');
        }
    });

    expect(fn () => SeedKnowledgeBaseDemoAction::run(new SeedKnowledgeBaseDemoData))
        ->toThrow(RuntimeException::class, 'Synthetic late demo feedback failure.');

    expect($triggered)->toBeTrue()
        ->and(KnowledgeBaseCollection::query()->count())->toBe(0)
        ->and(KnowledgeBaseArticle::query()->count())->toBe(0)
        ->and(KnowledgeBaseArticleVersion::query()->count())->toBe(0)
        ->and(KnowledgeBaseRelatedArticle::query()->count())->toBe(0)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(0);
});

it('keeps ordinary repeat action writes idempotent by identity', function (): void {
    $data = new SeedKnowledgeBaseDemoData;

    SeedKnowledgeBaseDemoAction::run($data);

    $collections = KnowledgeBaseCollection::query()
        ->orderBy('id')
        ->get(['id', 'parent_id', 'key', 'title', 'slug', 'description', 'sort_order', 'is_public'])
        ->map(static fn (KnowledgeBaseCollection $collection): array => $collection->toArray())
        ->all();
    $articles = KnowledgeBaseArticle::query()
        ->orderBy('id')
        ->get(['id', 'collection_id', 'current_version_id', 'title', 'slug', 'summary', 'status', 'search_weight', 'is_ai_readable'])
        ->map(static fn (KnowledgeBaseArticle $article): array => $article->toArray())
        ->all();
    $versions = KnowledgeBaseArticleVersion::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'version', 'title', 'summary', 'body', 'published_at'])
        ->map(static fn (KnowledgeBaseArticleVersion $version): array => $version->toArray())
        ->all();
    $relations = KnowledgeBaseRelatedArticle::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'related_article_id', 'relation_type', 'sort_order'])
        ->map(static fn (KnowledgeBaseRelatedArticle $relation): array => $relation->toArray())
        ->all();
    $feedback = KnowledgeBaseArticleFeedback::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
        ->map(static fn (KnowledgeBaseArticleFeedback $item): array => $item->toArray())
        ->all();

    SeedKnowledgeBaseDemoAction::run($data);

    expect(KnowledgeBaseCollection::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticle::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticleVersion::query()->count())->toBe(2)
        ->and(KnowledgeBaseRelatedArticle::query()->count())->toBe(1)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2)
        ->and(KnowledgeBaseCollection::query()
            ->orderBy('id')
            ->get(['id', 'parent_id', 'key', 'title', 'slug', 'description', 'sort_order', 'is_public'])
            ->map(static fn (KnowledgeBaseCollection $collection): array => $collection->toArray())
            ->all())->toBe($collections)
        ->and(KnowledgeBaseArticle::query()
            ->orderBy('id')
            ->get(['id', 'collection_id', 'current_version_id', 'title', 'slug', 'summary', 'status', 'search_weight', 'is_ai_readable'])
            ->map(static fn (KnowledgeBaseArticle $article): array => $article->toArray())
            ->all())->toBe($articles)
        ->and(KnowledgeBaseArticleVersion::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'version', 'title', 'summary', 'body', 'published_at'])
            ->map(static fn (KnowledgeBaseArticleVersion $version): array => $version->toArray())
            ->all())->toBe($versions)
        ->and(KnowledgeBaseRelatedArticle::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'related_article_id', 'relation_type', 'sort_order'])
            ->map(static fn (KnowledgeBaseRelatedArticle $relation): array => $relation->toArray())
            ->all())->toBe($relations)
        ->and(KnowledgeBaseArticleFeedback::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
            ->map(static fn (KnowledgeBaseArticleFeedback $item): array => $item->toArray())
            ->all())->toBe($feedback);
});

it('rolls back duplicate reconciliation and version recovery when a later vote fails', function (): void {
    SeedKnowledgeBaseDemoAction::run(new SeedKnowledgeBaseDemoData);

    $article = KnowledgeBaseArticle::query()->where('slug', 'installing-capell')->firstOrFail();
    $article->versions()->whereKey($article->current_version_id)->delete();
    $article->refresh();

    foreach (['knowledge-base-demo-positive', 'knowledge-base-demo-negative'] as $visitorIdentifier) {
        RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
            article: $article,
            helpful: $visitorIdentifier === 'knowledge-base-demo-positive',
            visitorIdentifier: $visitorIdentifier,
        ));
    }

    $feedbackBefore = KnowledgeBaseArticleFeedback::query()->orderBy('id')->get()->toArray();
    $versionsBefore = KnowledgeBaseArticleVersion::query()->orderBy('id')->get()->toArray();
    $articleBefore = $article->toArray();
    $deletedDuplicates = 0;
    $triggered = false;

    DB::listen(function (QueryExecuted $query) use (&$deletedDuplicates, &$triggered): void {
        $sql = strtolower(ltrim($query->sql));

        if (! str_contains($sql, 'knowledge_base_article_feedback')) {
            return;
        }

        if (str_starts_with($sql, 'delete')) {
            $deletedDuplicates++;
        }

        if (! $triggered && $deletedDuplicates === 2 && str_starts_with($sql, 'update')) {
            $triggered = true;

            throw new RuntimeException('Synthetic feedback reconciliation failure.');
        }
    });

    expect(fn () => SeedKnowledgeBaseDemoAction::run(new SeedKnowledgeBaseDemoData(force: true)))
        ->toThrow(RuntimeException::class, 'Synthetic feedback reconciliation failure.');

    expect($triggered)->toBeTrue()
        ->and($deletedDuplicates)->toBe(2)
        ->and(KnowledgeBaseArticleFeedback::query()->orderBy('id')->get()->toArray())->toBe($feedbackBefore)
        ->and(KnowledgeBaseArticleVersion::query()->orderBy('id')->get()->toArray())->toBe($versionsBefore)
        ->and($article->refresh()->toArray())->toBe($articleBefore);
});

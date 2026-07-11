<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\PruneKnowledgeBaseHistoryAction;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

uses(KnowledgeBaseTestCase::class);

function retentionKnowledgeBaseArticle(): KnowledgeBaseArticle
{
    $collection = KnowledgeBaseCollection::query()->create([
        'key' => 'retention-' . uniqid(),
        'title' => 'Retention',
        'slug' => 'retention-' . uniqid(),
    ]);

    return KnowledgeBaseArticle::query()->create([
        'collection_id' => $collection->getKey(),
        'title' => 'Retention article',
        'slug' => 'retention-article-' . uniqid(),
    ]);
}

it('prunes expired feedback while retaining recent feedback', function (): void {
    $article = retentionKnowledgeBaseArticle();
    $stale = KnowledgeBaseArticleFeedback::query()->create([
        'article_id' => $article->getKey(),
        'helpful' => true,
        'submitted_at' => now()->subDays(366),
    ]);
    $recent = KnowledgeBaseArticleFeedback::query()->create([
        'article_id' => $article->getKey(),
        'helpful' => false,
        'submitted_at' => now(),
    ]);

    expect(PruneKnowledgeBaseHistoryAction::run(365, 20))->toBe(1)
        ->and(KnowledgeBaseArticleFeedback::query()->find($stale->getKey()))->toBeNull()
        ->and(KnowledgeBaseArticleFeedback::query()->find($recent->getKey()))->not->toBeNull();
});

it('retains the configured number of old article versions', function (): void {
    $article = retentionKnowledgeBaseArticle();

    foreach (range(1, 4) as $number) {
        $version = KnowledgeBaseArticleVersion::query()->create([
            'article_id' => $article->getKey(),
            'version' => "v{$number}",
            'title' => "Version {$number}",
            'body' => '<p>Version body.</p>',
        ]);
        $version->forceFill([
            'created_at' => now()->subDays(366),
            'updated_at' => now()->subDays(366),
        ])->saveQuietly();
    }

    PruneKnowledgeBaseHistoryAction::run(365, 2);

    expect(KnowledgeBaseArticleVersion::query()->where('article_id', $article->getKey())->count())->toBe(2);
});

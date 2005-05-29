<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

uses(KnowledgeBaseTestCase::class);

it('seeds semantic demo content and keeps counts stable when repeated with force', function (): void {
    $arguments = [
        '--sites' => ' Demo Site , Another Site ',
        '--languages' => 'EN, fr',
    ];

    $exitCode = Artisan::call('capell:knowledge-base-demo', $arguments);
    $output = Artisan::output();

    expect($exitCode)->toBe(Command::SUCCESS)
        ->and($output)->toContain('sites: Demo Site, Another Site')
        ->and($output)->toContain('languages: en, fr')
        ->and($output)->toContain('Site and language options are compatibility no-ops');

    expect(KnowledgeBaseCollection::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticle::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticleVersion::query()->count())->toBe(2)
        ->and(KnowledgeBaseRelatedArticle::query()->count())->toBe(1)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticle::query()->where('slug', 'installing-capell')->exists())->toBeTrue()
        ->and(KnowledgeBaseArticle::query()->where('slug', 'cache-checklist')->exists())->toBeTrue();

    $relation = KnowledgeBaseRelatedArticle::query()
        ->whereBelongsTo(KnowledgeBaseArticle::query()->where('slug', 'installing-capell')->firstOrFail(), 'article')
        ->firstOrFail();
    $relationSnapshot = $relation->only(['id', 'article_id', 'related_article_id', 'relation_type', 'sort_order']);
    $feedbackSnapshot = KnowledgeBaseArticleFeedback::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
        ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
        ->all();

    KnowledgeBaseCollection::query()
        ->where('slug', 'getting-started')
        ->update(['title' => 'Stale collection']);

    KnowledgeBaseArticle::query()
        ->where('slug', 'installing-capell')
        ->update(['title' => 'Stale article']);

    KnowledgeBaseArticleVersion::query()
        ->where('version', 'v1')
        ->update(['body' => '<p>Stale body.</p>']);

    $forceExitCode = Artisan::call('capell:knowledge-base-demo', [...$arguments, '--force' => true]);
    $forceOutput = Artisan::output();

    expect($forceExitCode)->toBe(Command::SUCCESS)
        ->and($forceOutput)->toContain('with force');

    expect(KnowledgeBaseCollection::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticle::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticleVersion::query()->count())->toBe(2)
        ->and(KnowledgeBaseRelatedArticle::query()->count())->toBe(1)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2)
        ->and(KnowledgeBaseCollection::query()->where('title', 'Getting Started')->exists())->toBeTrue()
        ->and(KnowledgeBaseArticle::query()->where('title', 'Installing Capell')->exists())->toBeTrue()
        ->and(KnowledgeBaseArticleVersion::query()->where('body', 'like', '%Run the installer%')->exists())->toBeTrue()
        ->and(KnowledgeBaseRelatedArticle::query()->findOrFail($relation->getKey())->only(['id', 'article_id', 'related_article_id', 'relation_type', 'sort_order']))->toBe($relationSnapshot)
        ->and(KnowledgeBaseArticleFeedback::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
            ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
            ->all())->toBe($feedbackSnapshot);
});

it('restores a missing current version and public outputs when forced', function (): void {
    Artisan::call('capell:knowledge-base-demo');

    $article = KnowledgeBaseArticle::query()
        ->where('slug', 'installing-capell')
        ->firstOrFail();
    $feedbackSnapshot = KnowledgeBaseArticleFeedback::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'helpful', 'comment'])
        ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
        ->all();

    KnowledgeBaseArticleVersion::query()
        ->whereKey($article->current_version_id)
        ->delete();
    $article->refresh();

    expect($article->current_version_id)->toBeNull()
        ->and($article->currentVersion()->first())->toBeNull();

    expect(Artisan::call('capell:knowledge-base-demo', ['--force' => true]))
        ->toBe(Command::SUCCESS);

    $restoredArticle = $article->refresh()->load('currentVersion');

    expect($restoredArticle->current_version_id)->not->toBeNull()
        ->and($restoredArticle->currentVersion)->toBeInstanceOf(KnowledgeBaseArticleVersion::class)
        ->and($restoredArticle->currentVersion?->version)->toBe('v1')
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticleFeedback::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'helpful', 'comment'])
            ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
            ->all())->toBe($feedbackSnapshot);

    KnowledgeBaseArticleVersion::query()
        ->whereKey($restoredArticle->current_version_id)
        ->delete();

    expect(Artisan::call('capell:knowledge-base-demo', ['--force' => true]))
        ->toBe(Command::SUCCESS);

    $restoredAgain = $article->refresh()->load('currentVersion');

    expect($restoredAgain->current_version_id)->not->toBeNull()
        ->and($restoredAgain->currentVersion)->toBeInstanceOf(KnowledgeBaseArticleVersion::class)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2)
        ->and(KnowledgeBaseArticleFeedback::query()
            ->orderBy('id')
            ->get(['id', 'article_id', 'helpful', 'comment'])
            ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
            ->all())->toBe($feedbackSnapshot);

    $this->get('/docs/getting-started/installing-capell')
        ->assertOk()
        ->assertSee('Installing Capell');

    $this->get('/docs/llms.txt')
        ->assertOk()
        ->assertSee('## Installing Capell', false);
});

it('keeps demo feedback stable after a normal article version update', function (): void {
    Artisan::call('capell:knowledge-base-demo');

    $article = KnowledgeBaseArticle::query()
        ->where('slug', 'installing-capell')
        ->firstOrFail()
        ->load(['collection', 'currentVersion']);
    $feedbackBefore = KnowledgeBaseArticleFeedback::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
        ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
        ->all();

    UpdateKnowledgeBaseArticleAction::run($article, new UpdateKnowledgeBaseArticleData(
        collection: $article->collection,
        title: 'Installing Capell',
        body: '<p>Updated installation guidance.</p>',
        slug: 'installing-capell',
        summary: 'Updated installation guidance.',
        status: KnowledgeBaseArticleStatus::Published,
        searchWeight: 100,
    ));

    expect(KnowledgeBaseArticleVersion::query()->whereBelongsTo($article, 'article')->count())->toBe(2)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2);

    expect(Artisan::call('capell:knowledge-base-demo', ['--force' => true]))
        ->toBe(Command::SUCCESS)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(2);

    expect(KnowledgeBaseArticleFeedback::query()
        ->orderBy('id')
        ->get(['id', 'article_id', 'article_version_id', 'helpful', 'comment', 'deduplication_key'])
        ->map(static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->toArray())
        ->all())->toBe($feedbackBefore);
});

it('restores demo collections to the root after a private parent reparenting', function (): void {
    Artisan::call('capell:knowledge-base-demo');

    $privateParent = KnowledgeBaseCollection::query()->create([
        'key' => 'private-parent',
        'title' => 'Private Parent',
        'slug' => 'private-parent',
        'is_public' => false,
    ]);
    $gettingStarted = KnowledgeBaseCollection::query()
        ->where('slug', 'getting-started')
        ->firstOrFail();
    $gettingStarted->forceFill(['parent_id' => $privateParent->getKey()])->save();

    $this->get('/docs')
        ->assertOk()
        ->assertDontSee('Installing Capell');

    expect(Artisan::call('capell:knowledge-base-demo', ['--force' => true]))
        ->toBe(Command::SUCCESS);

    expect($gettingStarted->refresh()->parent_id)->toBeNull();

    $this->get('/docs')
        ->assertOk()
        ->assertSee('Getting Started')
        ->assertSee('Installing Capell');
});

it('reconciles all legacy demo votes before rebinding after version deletion', function (bool $deleteOriginalVersion): void {
    expect(Artisan::call('capell:knowledge-base-demo'))->toBe(Command::SUCCESS);

    $article = KnowledgeBaseArticle::query()->where('slug', 'installing-capell')->firstOrFail()->load('collection');
    $originalVersionId = $article->current_version_id;
    $originalFeedbackIds = KnowledgeBaseArticleFeedback::query()->orderBy('id')->pluck('id')->all();

    UpdateKnowledgeBaseArticleAction::run($article, new UpdateKnowledgeBaseArticleData(
        collection: $article->collection,
        title: $article->title,
        body: '<p>Version two installation guidance.</p>',
        slug: $article->slug,
        status: KnowledgeBaseArticleStatus::Published,
    ));
    $article->refresh();
    $currentVersionId = $article->current_version_id;

    foreach (['knowledge-base-demo-positive', 'knowledge-base-demo-negative'] as $visitorIdentifier) {
        RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
            article: $article,
            helpful: $visitorIdentifier === 'knowledge-base-demo-positive',
            visitorIdentifier: $visitorIdentifier,
        ));
    }

    expect(KnowledgeBaseArticleFeedback::query()->count())->toBe(4);

    $otherArticle = KnowledgeBaseArticle::query()->where('slug', 'cache-checklist')->firstOrFail();
    $unrelatedFeedback = [
        RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
            article: $article,
            helpful: true,
            visitorIdentifier: 'real-reader',
        )),
        RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
            article: $otherArticle,
            helpful: false,
            visitorIdentifier: 'knowledge-base-demo-positive',
        )),
    ];

    if ($deleteOriginalVersion) {
        $article->versions()->whereKey($originalVersionId)->delete();
    }

    $unrelatedSnapshot = array_map(
        static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->refresh()->toArray(),
        $unrelatedFeedback,
    );
    $expectedVersionId = $deleteOriginalVersion ? $currentVersionId : $originalVersionId;

    foreach ([true, false, true] as $force) {
        expect(Artisan::call('capell:knowledge-base-demo', ['--force' => $force]))->toBe(Command::SUCCESS);

        $feedback = KnowledgeBaseArticleFeedback::query()->whereKey($originalFeedbackIds)->orderBy('id')->get();

        expect(KnowledgeBaseArticleFeedback::query()->count())->toBe(4)
            ->and($feedback->modelKeys())->toBe($originalFeedbackIds);

        foreach ($feedback as $vote) {
            expect($vote->article_version_id)->toBe($expectedVersionId)
                ->and($vote->deduplication_key)->toBe(hash('sha256', implode(':', [
                    $article->id, $expectedVersionId, $vote->visitor_hash,
                ])));
        }

        expect(array_map(
            static fn (KnowledgeBaseArticleFeedback $feedback): array => $feedback->refresh()->toArray(),
            $unrelatedFeedback,
        ))->toBe($unrelatedSnapshot);
    }
})->with(['deleted v1' => true, 'retained v1' => false]);

it('keeps demo votes stable through a missing version ordinary rerun then force', function (): void {
    expect(Artisan::call('capell:knowledge-base-demo'))->toBe(Command::SUCCESS);

    $article = KnowledgeBaseArticle::query()->where('slug', 'installing-capell')->firstOrFail();
    $feedbackIds = KnowledgeBaseArticleFeedback::query()->orderBy('id')->pluck('id')->all();
    $article->versions()->whereKey($article->current_version_id)->delete();
    $snapshots = [];

    foreach ([false, false, true, true, false] as $force) {
        expect(Artisan::call('capell:knowledge-base-demo', ['--force' => $force]))->toBe(Command::SUCCESS);

        $article->refresh();
        $snapshots[] = [
            'versionId' => $article->current_version_id,
            'feedback' => KnowledgeBaseArticleFeedback::query()->orderBy('id')->get(),
        ];
    }

    expect($article->current_version_id)->not->toBeNull();

    foreach ($snapshots as $snapshot) {
        expect($snapshot['feedback']->modelKeys())->toBe($feedbackIds);

        foreach ($snapshot['feedback'] as $vote) {
            expect($vote->article_version_id)->toBe($snapshot['versionId'])
                ->and($vote->deduplication_key)->toBe(hash('sha256', implode(':', [
                    $article->id, $snapshot['versionId'] ?? 'none', $vote->visitor_hash,
                ])));
        }
    }
});

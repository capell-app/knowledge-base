<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleFeedbackSummaryAction;
use Capell\KnowledgeBase\Actions\ModerateKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleFeedbackRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticlePolicy;
use Capell\KnowledgeBase\Tests\Fixtures\Models\KnowledgeBasePolicyTestUser;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Capell\Tests\Support\LaravelDefaultCache;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

beforeEach(function (): void {
    Gate::policy(KnowledgeBaseArticle::class, KnowledgeBaseArticlePolicy::class);
});

function moderationManager(KnowledgeBaseArticle $article): ArticleFeedbackRelationManager
{
    $manager = new ArticleFeedbackRelationManager;
    $manager->ownerRecord = $article;

    return $manager;
}

function moderationTableAction(ArticleFeedbackRelationManager $manager, string $name, KnowledgeBaseArticleFeedback $feedback): Action
{
    $action = $manager->table(Table::make($manager))->getAction($name);
    throw_unless($action instanceof Action, LogicException::class, 'Expected a feedback review action.');

    return $action->record($feedback);
}

it('stores new feedback as pending review while retaining the immediate vote total', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $feedback = RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
        article: $article,
        helpful: true,
        comment: 'Private review context',
        visitorToken: str_repeat('a', 40),
    ));

    expect($feedback->fresh()?->getRawOriginal('moderation_status'))->toBe('pending')
        ->and($feedback->fresh()?->getAttribute('moderated_at'))->toBeNull()
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(1);
});

it('excludes rejected votes from the cached totals and restores approved votes', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $feedback = KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['helpful' => true]);
    KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['helpful' => false]);
    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));

    expect(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(2);

    ModerateKnowledgeBaseArticleFeedbackAction::run($article, $feedback, KnowledgeBaseFeedbackModerationStatus::Rejected);

    expect($feedback->fresh()?->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Rejected)
        ->and($feedback->fresh()?->moderated_at)->not->toBeNull()
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(1)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->helpfulFeedbackCount)->toBe(0);

    ModerateKnowledgeBaseArticleFeedbackAction::run($article, $feedback, KnowledgeBaseFeedbackModerationStatus::Approved);

    expect(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(2)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->helpfulFeedbackCount)->toBe(1);
});

it('resets the review only when a visitor changes the vote or comment', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $data = new RecordKnowledgeBaseArticleFeedbackData(article: $article, helpful: true, comment: 'Original', visitorToken: str_repeat('b', 40));
    $feedback = RecordKnowledgeBaseArticleFeedbackAction::run($data);
    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));
    ModerateKnowledgeBaseArticleFeedbackAction::run($article, $feedback, KnowledgeBaseFeedbackModerationStatus::Rejected);

    RecordKnowledgeBaseArticleFeedbackAction::run($data);

    expect($feedback->fresh()?->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Rejected)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(0);

    RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
        article: $article,
        helpful: false,
        comment: 'Updated',
        visitorToken: str_repeat('b', 40),
    ));

    expect($feedback->fresh()?->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Pending)
        ->and($feedback->fresh()?->moderated_at)->toBeNull()
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(1)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->helpfulFeedbackCount)->toBe(0)
        ->and(KnowledgeBaseArticleFeedback::query()->count())->toBe(1);
});

it('hides review actions and rejects direct writes for a viewer', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $feedback = KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create();
    $this->actingAs(new KnowledgeBasePolicyTestUser(assignedSiteIds: [1], permissions: ['View:KnowledgeBaseArticle']));
    $manager = moderationManager($article);

    foreach (['approve_feedback', 'reject_feedback'] as $name) {
        $action = moderationTableAction($manager, $name, $feedback);
        expect($action->isHidden())->toBeTrue();
        expect(fn (): mixed => $action->call())->toThrow(AuthorizationException::class);
    }

    expect(fn (): mixed => ModerateKnowledgeBaseArticleFeedbackAction::run($article, $feedback, KnowledgeBaseFeedbackModerationStatus::Rejected))
        ->toThrow(AuthorizationException::class)
        ->and($feedback->fresh()?->getRawOriginal('moderation_status'))->toBe('pending');
});

it('refuses feedback from another article even for a global operator', function (): void {
    $owner = KnowledgeBaseArticle::factory()->create();
    $feedback = KnowledgeBaseArticleFeedback::factory()->create();
    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));
    $action = moderationTableAction(moderationManager($owner), 'reject_feedback', $feedback);

    expect($action->isHidden())->toBeTrue()
        ->and(fn (): mixed => $action->call())->toThrow(HttpException::class)
        ->and($feedback->fresh()?->getRawOriginal('moderation_status'))->toBe('pending');
});

it('registers the feedback queue and runs authorised per-comment review actions', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $feedback = KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['comment' => '<script>private()</script>']);
    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));
    $manager = moderationManager($article);

    $commentColumn = $manager->table(Table::make($manager))->getColumn('comment');
    throw_unless($commentColumn instanceof TextColumn, LogicException::class, 'Expected the private comment column.');

    expect(KnowledgeBaseArticleResource::getRelations())->toContain(ArticleFeedbackRelationManager::class)
        ->and($commentColumn->isHtml())->toBeFalse()
        ->and(moderationTableAction($manager, 'reject_feedback', $feedback)->isHidden())->toBeFalse();

    moderationTableAction($manager, 'reject_feedback', $feedback)->call();
    expect($feedback->fresh()?->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Rejected);

    moderationTableAction($manager, 'approve_feedback', $feedback)->call();
    expect($feedback->fresh()?->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Approved);
});

it('keeps admin totals aligned with moderated public totals', function (): void {
    $article = KnowledgeBaseArticle::factory()->create();
    $feedback = KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['helpful' => true]);
    KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['helpful' => false]);
    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));
    ModerateKnowledgeBaseArticleFeedbackAction::run($article, $feedback, KnowledgeBaseFeedbackModerationStatus::Rejected);

    $table = KnowledgeBaseArticleResource::table(Table::make(moderationManager($article))->query(KnowledgeBaseArticle::query()));
    $record = $table->getQuery()?->whereKey($article->getKey())->firstOrFail();
    throw_unless($record instanceof KnowledgeBaseArticle, LogicException::class, 'Expected an article with feedback counts.');

    expect($record->getAttribute('feedback_count'))->toBe(1)
        ->and($record->getAttribute('helpful_feedback_count'))->toBe(0);
});

it('upgrades existing feedback and tolerates repeated migration operations', function (): void {
    $migration = require dirname(__DIR__, 3) . '/database/migrations/2026_11_14_000001_add_knowledge_base_feedback_moderation.php';
    throw_unless(is_object($migration) && method_exists($migration, 'up') && method_exists($migration, 'down'), LogicException::class, 'Expected a reversible migration.');
    $migration->down();
    $migration->down();
    $feedback = KnowledgeBaseArticleFeedback::factory()->create(['comment' => 'Existing feedback']);

    $migration->up();
    $migration->up();

    expect($feedback->fresh()?->getRawOriginal('moderation_status'))->toBe('pending')
        ->and($feedback->fresh()?->comment)->toBe('Existing feedback')
        ->and($feedback->fresh()?->moderated_at)->toBeNull()
        ->and(Schema::hasColumn($feedback->getTable(), 'moderation_status'))->toBeTrue();
});

it('shows the vote totals again from a cache that keeps no objects', function (): void {
    LaravelDefaultCache::use();
    $article = KnowledgeBaseArticle::factory()->create();
    KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['helpful' => true]);

    $first = BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article);

    expect($first->feedbackCount)->toBe(1)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article))->toEqual($first);
});

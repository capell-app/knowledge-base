<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Enums\KnowledgeBaseRelatedArticleType;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\RelatedArticlesRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticlePolicy;
use Capell\KnowledgeBase\Tests\Fixtures\Models\KnowledgeBasePolicyTestUser;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

beforeEach(function (): void {
    // The admin provider registers these policies whenever the relation manager can exist.
    Gate::policy(KnowledgeBaseArticle::class, KnowledgeBaseArticlePolicy::class);
    Gate::policy(KnowledgeBaseRelatedArticle::class, KnowledgeBaseArticlePolicy::class);
});

function relatedArticlesManagerFor(KnowledgeBaseArticle $owner): RelatedArticlesRelationManager
{
    $manager = new RelatedArticlesRelationManager;
    $manager->ownerRecord = $owner;

    return $manager;
}

/**
 * @param  array<string, mixed>  $data
 */
function relateThroughManager(RelatedArticlesRelationManager $manager, array $data, ?KnowledgeBaseRelatedArticle $existing = null): mixed
{
    $method = new ReflectionMethod($manager, 'relateArticle');

    return $method->invoke($manager, $data, $existing);
}

it('refuses to relate or re-point articles for an actor who cannot edit the owning article', function (): void {
    $owner = KnowledgeBaseArticle::factory()->create();
    $target = KnowledgeBaseArticle::factory()->create();
    $existing = KnowledgeBaseRelatedArticle::query()->create([
        'article_id' => $owner->getKey(),
        'related_article_id' => $target->getKey(),
        'relation_type' => KnowledgeBaseRelatedArticleType::Related->value,
        'sort_order' => 0,
    ]);
    $other = KnowledgeBaseArticle::factory()->create();

    $this->actingAs(new KnowledgeBasePolicyTestUser(assignedSiteIds: [1], permissions: [
        'ViewAny:KnowledgeBaseArticle',
        'View:KnowledgeBaseArticle',
    ]));

    $manager = relatedArticlesManagerFor($owner);
    $table = $manager->table(Table::make($manager));
    $relateAction = collect($table->getHeaderActions())->first();
    throw_unless($relateAction instanceof Action, LogicException::class, 'Expected a related article action.');
    expect($relateAction->isHidden())->toBeTrue()
        ->and($table->getAction('update_relation')?->record($existing)->isHidden())->toBeTrue();

    $data = ['related_article_id' => $other->getKey(), 'relation_type' => KnowledgeBaseRelatedArticleType::Related->value, 'sort_order' => 1];

    expect(fn (): mixed => relateThroughManager($manager, $data))->toThrow(HttpException::class)
        ->and(fn (): mixed => relateThroughManager($manager, $data, $existing))->toThrow(HttpException::class)
        ->and(KnowledgeBaseRelatedArticle::query()->where('article_id', $owner->getKey())->pluck('related_article_id')->all())
        ->toBe([$target->getKey()]);
});

it('refuses to update a relation that belongs to a different article', function (): void {
    $owner = KnowledgeBaseArticle::factory()->create();
    $foreignOwner = KnowledgeBaseArticle::factory()->create();
    $target = KnowledgeBaseArticle::factory()->create();
    $foreignRelation = KnowledgeBaseRelatedArticle::query()->create([
        'article_id' => $foreignOwner->getKey(),
        'related_article_id' => $target->getKey(),
        'relation_type' => KnowledgeBaseRelatedArticleType::Related->value,
        'sort_order' => 0,
    ]);
    $replacement = KnowledgeBaseArticle::factory()->create();

    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));

    expect(fn (): mixed => relateThroughManager(relatedArticlesManagerFor($owner), [
        'related_article_id' => $replacement->getKey(),
        'relation_type' => KnowledgeBaseRelatedArticleType::Related->value,
    ], $foreignRelation))->toThrow(HttpException::class)
        ->and(KnowledgeBaseRelatedArticle::query()->whereKey($foreignRelation->getKey())->exists())->toBeTrue();
});

it('lets an operator who can edit the article relate another article', function (): void {
    $owner = KnowledgeBaseArticle::factory()->create();
    $target = KnowledgeBaseArticle::factory()->create();

    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));

    relateThroughManager(relatedArticlesManagerFor($owner), [
        'related_article_id' => $target->getKey(),
        'relation_type' => KnowledgeBaseRelatedArticleType::Related->value,
    ]);

    expect(KnowledgeBaseRelatedArticle::query()->where('article_id', $owner->getKey())->pluck('related_article_id')->all())
        ->toBe([$target->getKey()]);
});

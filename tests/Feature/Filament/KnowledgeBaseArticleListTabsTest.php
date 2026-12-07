<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\ListKnowledgeBaseArticles;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Tests\Fixtures\Models\KnowledgeBasePolicyTestUser;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

uses(KnowledgeBaseTestCase::class);

it('splits the article list into draft and published tabs with a badge on drafts', function (): void {
    $drafts = KnowledgeBaseArticle::factory()->count(2)->create(['status' => KnowledgeBaseArticleStatus::Draft]);
    $published = KnowledgeBaseArticle::factory()->create(['status' => KnowledgeBaseArticleStatus::Published]);
    $archived = KnowledgeBaseArticle::factory()->create(['status' => KnowledgeBaseArticleStatus::Archived]);

    $this->actingAs(new KnowledgeBasePolicyTestUser(global: true));

    $tabs = (new ListKnowledgeBaseArticles)->getTabs();
    $idsFor = static fn (string $tab): array => $tabs[$tab]->modifyQuery(KnowledgeBaseArticleResource::getEloquentQuery())->orderBy('id')->pluck('id')->all();

    expect(array_keys($tabs))->toBe(['all', 'draft', 'published'])
        ->and($tabs['draft']->getBadge())->toEqual(2)
        ->and($tabs['published']->getBadge())->toBeNull()
        ->and($idsFor('all'))->toBe([...$drafts->modelKeys(), $published->getKey(), $archived->getKey()])
        ->and($idsFor('draft'))->toBe($drafts->modelKeys())
        ->and($idsFor('published'))->toBe([$published->getKey()]);
});

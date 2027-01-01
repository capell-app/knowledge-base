<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\RelateKnowledgeBaseArticlesAction;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\RelatedArticlesRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

it('takes a related article off the list and leaves the article itself', function (): void {
    test()->actingAsAdmin();
    $article = KnowledgeBaseArticle::factory()->createOne();
    $related = KnowledgeBaseArticle::factory()->createOne();
    $link = RelateKnowledgeBaseArticlesAction::run($article, $related);

    Livewire::test(RelatedArticlesRelationManager::class, ['ownerRecord' => $article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()
        ->callTableAction('remove_relation', $link)
        ->assertHasNoTableActionErrors();

    expect($article->relatedArticleLinks()->exists())->toBeFalse()
        ->and(KnowledgeBaseArticle::query()->whereKey($related->getKey())->exists())->toBeTrue();
});

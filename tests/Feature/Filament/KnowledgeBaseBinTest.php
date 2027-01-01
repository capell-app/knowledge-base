<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\PruneKnowledgeBaseHistoryAction;
use Capell\KnowledgeBase\Actions\RelateKnowledgeBaseArticlesAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\ListKnowledgeBaseArticles;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\RelatedArticlesRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\CreateKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\ListKnowledgeBaseCollections;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\get;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

beforeEach(function (): void {
    test()->actingAsAdmin();
    $this->collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides'));
    $this->article = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $this->collection,
        title: 'Drying a wet book',
        body: '<p>Lay blotting paper between the pages.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
});

it('takes a deleted article off the site and brings it back with its address and its words', function (): void {
    Livewire::test(ListKnowledgeBaseArticles::class)
        ->callAction(TestAction::make('delete')->table($this->article))
        ->assertCanNotSeeTableRecords([$this->article]);
    get('/docs/guides/drying-a-wet-book')->assertNotFound();

    // The daily clean-up leaves the words of an article in the bin alone.
    KnowledgeBaseArticleVersion::query()->update(['created_at' => now()->subYears(3)]);
    PruneKnowledgeBaseHistoryAction::run(30, 1);

    Livewire::test(ListKnowledgeBaseArticles::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$this->article])
        ->assertTableColumnStateSet('public_availability', __('capell-knowledge-base::generic.admin.availability.deleted'), $this->article)
        ->callAction(TestAction::make('restore')->table($this->article));
    get('/docs/guides/drying-a-wet-book')->assertOk()->assertSee('blotting paper');
});

it('keeps the current words of an article in the bin when older versions are cleared', function (): void {
    foreach (['v2', 'v3'] as $version) {
        KnowledgeBaseArticleVersion::factory()->createOne(['article_id' => $this->article->getKey(), 'version' => $version]);
    }

    KnowledgeBaseArticleVersion::query()->update(['created_at' => now()->subYears(3)]);
    $this->article->delete();
    PruneKnowledgeBaseHistoryAction::run(30, 1);

    expect($this->article->versions()->pluck('version')->sort()->values()->all())->toBe(['v1', 'v3']);
});

it('deletes an article for good from the bin only', function (): void {
    $list = Livewire::test(ListKnowledgeBaseArticles::class)
        ->assertActionHidden(TestAction::make('forceDelete')->table($this->article));
    $this->article->delete();

    $list->filterTable('trashed', false)->callAction(TestAction::make('forceDelete')->table($this->article));

    expect(KnowledgeBaseArticle::withTrashed()->count())->toBe(0)
        ->and(KnowledgeBaseArticleVersion::query()->count())->toBe(0);
});

it('leaves an article in the bin out of the related articles', function (): void {
    $other = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $this->collection,
        title: 'Pressing flowers',
        body: '<p>Use a heavy book.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
    $link = RelateKnowledgeBaseArticlesAction::run($this->article, $other);
    $other->delete();

    Livewire::test(RelatedArticlesRelationManager::class, ['ownerRecord' => $this->article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()
        ->assertCanNotSeeTableRecords([$link]);
    get('/docs/guides/drying-a-wet-book')->assertOk()->assertDontSee('Pressing flowers');
});

it('deletes a collection only when nothing is in it, and brings it back', function (): void {
    $this->article->delete();
    $list = Livewire::test(ListKnowledgeBaseCollections::class)
        ->callAction(TestAction::make('delete')->table($this->collection))
        ->assertNotified(__('capell-knowledge-base::generic.admin.notifications.collection_not_empty'));

    expect($this->collection->refresh()->trashed())->toBeFalse();

    $this->article->forceDelete();
    $list->callAction(TestAction::make('delete')->table($this->collection));
    expect($this->collection->refresh()->trashed())->toBeTrue();

    $list->filterTable('trashed', false)->callAction(TestAction::make('restore')->table($this->collection));
    expect($this->collection->refresh()->trashed())->toBeFalse();
});

it('says that something in the bin has a slug or a key', function (): void {
    $this->article->delete();
    Livewire::test(CreateKnowledgeBaseArticle::class)
        ->fillForm(['collection_id' => $this->collection->getKey(), 'title' => 'Drying a wet book', 'body' => '<p>Once more.</p>'])
        ->call('create')
        ->assertHasFormErrors(['slug' => __('capell-knowledge-base::generic.validation.taken_in_bin')]);

    $empty = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Empty'));
    $empty->delete();
    Livewire::test(CreateKnowledgeBaseCollection::class)
        ->fillForm(['title' => 'Empty'])
        ->call('create')
        ->assertHasFormErrors(['slug' => __('capell-knowledge-base::generic.validation.taken_in_bin')]);

    expect(KnowledgeBaseCollection::withTrashed()->count())->toBe(2);
});

it('keeps what is in the bin off the site when the bin is taken away', function (): void {
    $this->article->delete();
    $migration = require dirname(__DIR__, 3) . '/database/migrations/2026_12_30_000020_add_a_bin_to_the_knowledge_base.php';
    $migration->down();

    $status = DB::table('knowledge_base_articles')->value('status');
    $migration->up();

    expect($status)->toBe(KnowledgeBaseArticleStatus::Archived->value)
        ->and(KnowledgeBaseArticle::query()->count())->toBe(1);
});

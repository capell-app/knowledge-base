<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\KnowledgeBase\Actions\ConfirmKnowledgeBaseCollectionVisibilityAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\SiteDiscovery\Jobs\RegenerateSiteSitemapIncrementallyJob;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

beforeEach(function (): void {
    Site::factory()->withTranslations()->create();
    $this->collection = KnowledgeBaseCollection::factory()->createOne();
    $this->article = KnowledgeBaseArticle::factory()->createOne(['collection_id' => $this->collection->getKey(), 'status' => KnowledgeBaseArticleStatus::Published, 'published_at' => now()]);
    // Past the time in which Site Discovery holds back a repeated request.
    Cache::flush();
    Queue::fake();
});

it('asks for one new sitemap when a collection or article is made, changed, hidden or deleted', function (Closure $save): void {
    $save($this->collection, $this->article);

    Queue::assertPushed(RegenerateSiteSitemapIncrementallyJob::class, 1);
})->with([
    'collection made' => [static fn () => KnowledgeBaseCollection::factory()->createOne()],
    'collection changed' => [static fn (KnowledgeBaseCollection $collection) => $collection->update(['slug' => 'elsewhere'])],
    'collection hidden' => [static fn (KnowledgeBaseCollection $collection) => $collection->update(['is_public' => false])],
    'collection deleted' => [static function (KnowledgeBaseCollection $collection, KnowledgeBaseArticle $article): void {
        KnowledgeBaseArticle::query()->toBase()->delete();
        $collection->delete();
    }],
    'article made' => [static fn (KnowledgeBaseCollection $collection) => KnowledgeBaseArticle::factory()->createOne(['collection_id' => $collection->getKey()])],
    'article saved in the editor, which stores several records' => [static fn (KnowledgeBaseCollection $collection, KnowledgeBaseArticle $article) => UpdateKnowledgeBaseArticleAction::run($article, new UpdateKnowledgeBaseArticleData(collection: $collection, title: 'Moved', body: 'Words', status: KnowledgeBaseArticleStatus::Published))],
    'article hidden' => [static fn (KnowledgeBaseCollection $collection, KnowledgeBaseArticle $article) => $article->update(['status' => KnowledgeBaseArticleStatus::Draft])],
    'article deleted' => [static fn (KnowledgeBaseCollection $collection, KnowledgeBaseArticle $article) => $article->delete()],
]);

it('asks for every site, also after one that has no address yet', function (): void {
    Site::query()->sole()->siteDomains()->delete();
    $others = Site::factory()->count(2)->withTranslations()->create();
    // The new sites asked for theirs.
    Cache::flush();
    Queue::fake();

    $this->collection->update(['is_public' => false]);

    foreach ($others as $site) {
        Queue::assertPushed(RegenerateSiteSitemapIncrementallyJob::class, static fn (RegenerateSiteSitemapIncrementallyJob $job): bool => $job->siteId === $site->id);
    }
});

it('waits until the save is stored, and asks for nothing when it is not', function (): void {
    DB::transaction(function (): void {
        $this->article->update(['title' => 'Stored']);
        Queue::assertNotPushed(RegenerateSiteSitemapIncrementallyJob::class);
    });
    Queue::assertPushed(RegenerateSiteSitemapIncrementallyJob::class, 1);
    Cache::flush();
    Queue::fake();

    DB::beginTransaction();
    $this->collection->update(['is_public' => false]);
    Queue::assertNotPushed(RegenerateSiteSitemapIncrementallyJob::class);
    DB::rollBack();

    Queue::assertNotPushed(RegenerateSiteSitemapIncrementallyJob::class);
});

it('asks for no sitemap when only the confirmed date is stored', function (): void {
    test()->actingAsAdmin();
    KnowledgeBaseCollection::query()->toBase()->update(['visibility_confirmed_at' => null]);
    Queue::fake();
    $admin = auth()->user();
    assert($admin instanceof User);
    ConfirmKnowledgeBaseCollectionVisibilityAction::run($this->collection, $admin);

    Queue::assertNotPushed(RegenerateSiteSitemapIncrementallyJob::class);
});

it('saves as before while Site Discovery is switched off', function (): void {
    CapellCore::markPackageDisabled('capell-app/site-discovery');

    $this->collection->update(['is_public' => false]);

    Queue::assertNotPushed(RegenerateSiteSitemapIncrementallyJob::class);
    expect($this->collection->refresh()->is_public)->toBeFalse();
});

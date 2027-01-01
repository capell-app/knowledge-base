<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\get;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class);

beforeEach(function (): void {
    Storage::fake('page_cache');
    Cache::clear();
    config([
        'capell-html-cache.enabled' => true,
        'capell-html-cache.write_enabled' => true,
        'capell-html-cache.request_coalescing.enabled' => false,
    ]);

    $english = Language::factory()->createOne(['code' => 'en', 'status' => true]);
    $site = Site::factory()->language($english)->withTranslations($english)->createOne(['status' => true]);
    $site->siteDomains()->forceDelete();
    SiteDomain::query()->create(['site_id' => $site->id, 'language_id' => $english->id, 'scheme' => 'https', 'domain' => 'help.test', 'status' => true, 'default' => true]);

    $this->guides = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides'));
});

function visitedHelpArticle(KnowledgeBaseCollection $collection, KnowledgeBaseArticleStatus $status): KnowledgeBaseArticle
{
    return CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(collection: $collection, title: 'First', body: '<p>Words</p>', slug: 'first', status: $status));
}

function notThereYet(string $path): void
{
    get('https://help.test' . $path)->assertNotFound();
    // The second visit is answered from the stored copy, which is what has to make way.
    get('https://help.test' . $path)->assertNotFound()->assertHeader('X-Frontend-Cache', 'HIT');
}

function nowThere(string $path): void
{
    defer()->invoke();
    get('https://help.test' . $path)->assertOk();
}

function saveVisitedArticle(KnowledgeBaseArticle $article, string $slug): void
{
    UpdateKnowledgeBaseArticleAction::run($article->refresh(), new UpdateKnowledgeBaseArticleData(
        collection: $article->collection,
        title: 'First',
        body: '<p>Words</p>',
        slug: $slug,
        status: KnowledgeBaseArticleStatus::Published,
    ));
}

it('shows an article published at an address somebody had already visited', function (): void {
    notThereYet('/docs/guides/first');
    visitedHelpArticle($this->guides, KnowledgeBaseArticleStatus::Published);
    nowThere('/docs/guides/first');
});

it('shows a draft that somebody visited once it is published', function (): void {
    $draft = visitedHelpArticle($this->guides, KnowledgeBaseArticleStatus::Draft);
    notThereYet('/docs/guides/first');
    saveVisitedArticle($draft, 'first');
    nowThere('/docs/guides/first');
});

it('shows an article moved to an address somebody had already visited', function (): void {
    $article = visitedHelpArticle($this->guides, KnowledgeBaseArticleStatus::Published);
    notThereYet('/docs/guides/second');
    saveVisitedArticle($article, 'second');
    nowThere('/docs/guides/second');
});

it('shows the articles of a collection given a visited address, or made public', function (string $slug, bool $wasPublic): void {
    visitedHelpArticle($this->guides, KnowledgeBaseArticleStatus::Published);
    $save = fn (string $to, bool $public): mixed => UpdateKnowledgeBaseCollectionAction::run($this->guides->refresh(), new UpdateKnowledgeBaseCollectionData(title: 'Guides', slug: $to, isPublic: $public));
    $save('guides', $wasPublic);
    notThereYet('/docs/' . $slug . '/first');
    $save($slug, true);
    nowThere('/docs/' . $slug . '/first');
})->with(['a new address' => ['manuals', true], 'made public' => ['guides', false]]);

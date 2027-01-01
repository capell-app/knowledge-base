<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\DiscoveryFoundation\Data\PublicUrlData;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Support\PublicUrls\KnowledgeBasePublicUrlContributor;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class);

beforeEach(function (): void {
    $this->english = Language::factory()->createOne(['code' => 'en', 'status' => true]);
    $this->site = Site::factory()->language($this->english)->withTranslations($this->english)->createOne(['status' => true]);
    $this->site->siteDomains()->forceDelete();
    SiteDomain::query()->create(['site_id' => $this->site->id, 'language_id' => $this->english->id, 'scheme' => 'https', 'domain' => 'help.test', 'status' => true, 'default' => true]);

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides')),
        title: 'Drying a wet book',
        body: "<h2>First steps</h2><p>Don't rub. Lay blotting paper between the pages.</p><script>alert(1)</script>",
        status: KnowledgeBaseArticleStatus::Published,
    ));
});

it('lists an article once for a site and language, at an address that opens it', function (): void {
    $german = Language::factory()->createOne(['code' => 'de', 'status' => true]);

    foreach ([
        ['language_id' => $this->english->id, 'domain' => 'switched-off.test', 'status' => false],
        ['language_id' => $this->english->id, 'domain' => 'www.help.test', 'status' => true],
        ['language_id' => $german->id, 'domain' => 'help.test', 'path' => '/de', 'status' => true],
    ] as $domain) {
        SiteDomain::query()->create(['site_id' => $this->site->id, 'scheme' => 'https', 'default' => false, ...$domain]);
    }

    $addresses = resolve(KnowledgeBasePublicUrlContributor::class)->publicUrls()
        ->map(static fn (PublicUrlData $url): string => $url->language->code . ' ' . $url->canonicalUrl)
        ->sort()->values()->all();

    expect($addresses)->toBe([
        'de https://help.test/docs/guides/drying-a-wet-book',
        'en https://help.test/docs/guides/drying-a-wet-book',
    ]);
});

it('gives Search the words visitors read in an article', function (): void {
    $words = resolve(KnowledgeBasePublicUrlContributor::class)->publicUrls()->sole()->bodyText;

    expect($words)->toContain("Don't rub", 'blotting paper')
        ->not->toContain('alert(1)')
        ->not->toContain('<p>');
});

<?php

declare(strict_types=1);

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
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

use function Pest\Laravel\get;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

function helpCollection(string $title = 'Guides'): KnowledgeBaseCollection
{
    return CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: $title));
}

function helpArticle(KnowledgeBaseCollection $collection, string $slug, KnowledgeBaseArticleStatus $status = KnowledgeBaseArticleStatus::Published): KnowledgeBaseArticle
{
    return CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(collection: $collection, title: $slug, body: '<p>Words</p>', slug: $slug, status: $status));
}

function readdress(KnowledgeBaseArticle $article, string $slug, ?KnowledgeBaseCollection $collection = null, KnowledgeBaseArticleStatus $status = KnowledgeBaseArticleStatus::Published): KnowledgeBaseArticle
{
    return UpdateKnowledgeBaseArticleAction::run($article->refresh(), new UpdateKnowledgeBaseArticleData(
        collection: $collection ?? $article->collection,
        title: $article->title,
        body: '<p>Words</p>',
        slug: $slug,
        status: $status,
    ));
}

function renameCollection(KnowledgeBaseCollection $collection, string $slug, bool $isPublic = true): void
{
    UpdateKnowledgeBaseCollectionAction::run($collection->refresh(), new UpdateKnowledgeBaseCollectionData(title: $collection->title, slug: $slug, isPublic: $isPublic));
}

function sentOnTo(string $from, string $to): void
{
    $response = get($from)->assertStatus(301)->assertRedirect($to);

    // Kept by no browser for good: an address changed back would otherwise go round in a circle.
    expect($response->headers->get('Cache-Control'))->toContain('no-cache');
}

it('sends every address a published article ever had to the present one in one step', function (): void {
    $guides = helpCollection();
    $article = helpArticle($guides, 'first');
    readdress($article, 'second');
    readdress($article, 'third');

    get('/docs/guides/third')->assertOk();
    sentOnTo('/docs/guides/first', '/docs/guides/third');
    sentOnTo('/docs/guides/second?from=mail', '/docs/guides/third?from=mail');
});

it('makes no circle when an address is changed back', function (): void {
    $article = helpArticle(helpCollection(), 'first');
    readdress($article, 'second');
    readdress($article, 'first');

    get('/docs/guides/first')->assertOk();
    sentOnTo('/docs/guides/second', '/docs/guides/first');
});

it('follows an article moved to another collection and a collection given a new address', function (): void {
    $guides = helpCollection();
    $article = helpArticle($guides, 'first');
    readdress($article, 'first', helpCollection('Manuals'));
    renameCollection($article->refresh()->collection, 'handbooks');

    get('/docs/handbooks/first')->assertOk();
    sentOnTo('/docs/guides/first', '/docs/handbooks/first');
    sentOnTo('/docs/manuals/first', '/docs/handbooks/first');
});

it('gives an old address to whatever uses it now', function (): void {
    $guides = helpCollection();
    $first = helpArticle($guides, 'first');
    readdress($first, 'second');

    $newcomer = helpArticle($guides, 'first');
    get('/docs/guides/first')->assertOk();

    // The address was the newcomer's last, so it is the newcomer that it leads to from now on.
    readdress($newcomer, 'third');
    sentOnTo('/docs/guides/first', '/docs/guides/third');
});

it('shows nothing at the old address when a draft has taken it since', function (): void {
    $guides = helpCollection();
    readdress(helpArticle($guides, 'first'), 'second');
    helpArticle($guides, 'first', KnowledgeBaseArticleStatus::Draft);

    get('/docs/guides/first')->assertNotFound();
});

it('keeps drafts and articles that are not public out of reach', function (): void {
    $guides = helpCollection();
    $draft = helpArticle($guides, 'draft-one', KnowledgeBaseArticleStatus::Draft);
    readdress($draft, 'draft-two', status: KnowledgeBaseArticleStatus::Draft);
    readdress($draft, 'draft-two');

    $withdrawn = helpArticle($guides, 'first');
    readdress($withdrawn, 'second');
    readdress($withdrawn, 'second', status: KnowledgeBaseArticleStatus::Draft);

    $hidden = helpArticle(helpCollection('Staff'), 'rota');
    readdress($hidden, 'hours');
    renameCollection($hidden->collection, 'team', isPublic: false);

    foreach (['/docs/guides/draft-one', '/docs/guides/first', '/docs/staff/rota', '/docs/staff/hours'] as $address) {
        get($address)->assertNotFound();
    }
});

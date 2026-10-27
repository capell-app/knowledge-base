<?php

declare(strict_types=1);

use Capell\HtmlCache\Support\ModelServing\ModelEventRegistrar;
use Capell\HtmlCache\Support\ModelServing\RetrievedModelStore;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\ResolveNextKnowledgeBaseArticleVersionLabelAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Database\Eloquent\Model;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('automatically versions article updates with strict attributes and cache retrieval tracking', function (?string $version, KnowledgeBaseArticleStatus $status): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Public Docs'));
    $article = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Original article',
        body: '<p>Original body.</p>',
        status: $status,
    ));
    $originalVersionId = $article->current_version_id;
    $dispatcher = Model::getEventDispatcher();
    throw_unless($dispatcher !== null, RuntimeException::class);
    $strict = Model::preventsAccessingMissingAttributes();
    Model::setEventDispatcher(clone $dispatcher);
    Model::preventAccessingMissingAttributes();

    try {
        $store = new RetrievedModelStore;
        app()->instance(RetrievedModelStore::class, $store);
        (new ModelEventRegistrar)->registerModels();

        $updated = (new UpdateKnowledgeBaseArticleAction)->handle($article, new UpdateKnowledgeBaseArticleData(
            collection: $collection,
            title: 'Revised article',
            body: '<p>Revised body.</p>',
            version: $version,
            status: $status,
        ));

        expect($updated->status)->toBe($status)
            ->and($updated->current_version_id)->not->toBe($originalVersionId)
            ->and($updated->currentVersion?->version)->toBe('v2')
            ->and($updated->currentVersion?->body)->toBe('<p>Revised body.</p>')
            ->and($updated->currentVersion?->published_at !== null)->toBe($status === KnowledgeBaseArticleStatus::Published)
            ->and($updated->versions()->orderBy('id')->get()->pluck('version')->all())->toBe(['v1', 'v2'])
            ->and($store->tracked((new KnowledgeBaseArticleVersion)->getMorphClass()))->toBe(2);
    } finally {
        Model::preventAccessingMissingAttributes($strict);
        Model::setEventDispatcher($dispatcher);
    }
})->with([null, '', '   '])->with([KnowledgeBaseArticleStatus::Draft, KnowledgeBaseArticleStatus::Published]);

it('resolves the next label from the latest version or falls back to the history count', function (array $labels, string $expected): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Public Docs'));
    $article = KnowledgeBaseArticle::query()->create([
        'collection_id' => $collection->getKey(),
        'title' => 'Article',
        'slug' => 'article',
    ]);

    foreach ($labels as $label) {
        $article->versions()->create(['version' => $label, 'title' => 'Article', 'body' => '<p>Body.</p>']);
    }

    expect(ResolveNextKnowledgeBaseArticleVersionLabelAction::run($article))->toBe($expected);
})->with([
    'no history' => [[], 'v1'],
    'custom label' => [['release'], 'v2'],
    'numeric label' => [['v9'], 'v10'],
    'latest by identifier' => [['v20', 'v3'], 'v4'],
]);

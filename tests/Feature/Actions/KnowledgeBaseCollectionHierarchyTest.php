<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseNavigationAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\FindKnowledgeBaseCollectionCyclesAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Data\PublicKnowledgeBaseNavigationItemData;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;

uses(KnowledgeBaseTestCase::class);

/**
 * @return array{root: KnowledgeBaseCollection, child: KnowledgeBaseCollection, grandchild: KnowledgeBaseCollection, other: KnowledgeBaseCollection}
 */
function knowledgeBaseTree(): array
{
    $root = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides'));
    $child = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Setup', parent: $root));
    $grandchild = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Domains', parent: $child));
    $other = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Billing'));

    return compact('root', 'child', 'grandchild', 'other');
}

function moveKnowledgeBaseCollection(KnowledgeBaseCollection $collection, ?KnowledgeBaseCollection $parent): KnowledgeBaseCollection
{
    return UpdateKnowledgeBaseCollectionAction::run($collection, new UpdateKnowledgeBaseCollectionData(
        title: $collection->title,
        slug: $collection->slug,
        key: $collection->key,
        parent: $parent,
    ));
}

it('rejects making a collection its own parent or the child of its own descendants', function (string $target, string $message): void {
    $tree = knowledgeBaseTree();
    $before = KnowledgeBaseCollection::query()->pluck('parent_id', 'id')->all();

    try {
        moveKnowledgeBaseCollection($tree['root'], $tree[$target]);
        Assert::fail('Expected the parent change to be rejected.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('parent_id')
            ->and($exception->errors()['parent_id'][0])->toContain($message);
    }

    expect(KnowledgeBaseCollection::query()->pluck('parent_id', 'id')->all())->toBe($before)
        ->and(FindKnowledgeBaseCollectionCyclesAction::run())->toBe([]);
})->with([
    'self' => ['root', 'cannot be its own parent'],
    'direct child' => ['child', 'is inside this collection'],
    'deeper descendant' => ['grandchild', 'is inside this collection'],
]);

it('allows moving a collection under an unrelated branch or to the top level', function (): void {
    $tree = knowledgeBaseTree();

    expect(moveKnowledgeBaseCollection($tree['child'], $tree['other'])->parent_id)->toBe($tree['other']->getKey())
        ->and(moveKnowledgeBaseCollection($tree['child']->refresh(), null)->parent_id)->toBeNull();
});

it('offers only parents outside the edited branch', function (): void {
    $tree = knowledgeBaseTree();
    $schema = KnowledgeBaseCollectionResource::form(Schema::make(new SchemaStateHarness)->model($tree['child'])->statePath('data'));
    $schema->fill($tree['child']->attributesToArray());
    $picker = collect($schema->getFlatComponents())->first(fn (mixed $component): bool => $component instanceof Select && $component->getName() === 'parent_id');
    Assert::assertInstanceOf(Select::class, $picker);

    expect(array_keys($picker->getOptions()))->toEqualCanonicalizing([$tree['root']->getKey(), $tree['other']->getKey()]);
});

it('reports collections already detached from the root by a loop', function (): void {
    $tree = knowledgeBaseTree();
    KnowledgeBaseCollection::query()->whereKey($tree['child']->getKey())->update(['parent_id' => $tree['grandchild']->getKey()]);

    expect(FindKnowledgeBaseCollectionCyclesAction::run())->toEqualCanonicalizing([$tree['child']->getKey(), $tree['grandchild']->getKey()]);

    $schema = KnowledgeBaseCollectionResource::form(Schema::make(new SchemaStateHarness)->model($tree['child']->refresh())->statePath('data'));
    $schema->fill($tree['child']->attributesToArray());
    $picker = collect($schema->getFlatComponents())->first(fn (mixed $component): bool => $component instanceof Select && $component->getName() === 'parent_id');
    Assert::assertInstanceOf(Select::class, $picker);

    $helper = $picker->getChildSchema(Select::BELOW_CONTENT_SCHEMA_KEY)?->getComponents()[0] ?? null;
    Assert::assertInstanceOf(Text::class, $helper);

    $content = $helper->getContent();
    Assert::assertIsString($content);

    expect($content)->toBe(__('capell-knowledge-base::generic.admin.fields.parent_collection_detached'))
        ->and(moveKnowledgeBaseCollection($tree['child']->refresh(), null)->parent_id)->toBeNull()
        ->and(FindKnowledgeBaseCollectionCyclesAction::run())->toBe([]);
});

it('keeps public navigation and direct article routes unchanged after a rejected parent change', function (string $target): void {
    $tree = knowledgeBaseTree();

    foreach (['root' => 'Root Article', 'child' => 'Child Article', 'grandchild' => 'Grandchild Article'] as $key => $title) {
        CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
            collection: $tree[$key],
            title: $title,
            body: '<p>Body of ' . $title . '.</p>',
            status: KnowledgeBaseArticleStatus::Published,
        ));
    }

    $navigationBefore = BuildPublicKnowledgeBaseNavigationAction::run()->toArray();
    $pathsBefore = ['/docs/guides/root-article', '/docs/setup/child-article', '/docs/domains/grandchild-article'];

    expect(fn () => moveKnowledgeBaseCollection($tree['root'], $tree[$target]))->toThrow(ValidationException::class);

    $navigationAfter = BuildPublicKnowledgeBaseNavigationAction::run()->toArray();

    $guides = BuildPublicKnowledgeBaseNavigationAction::run()->all();
    $setup = $guides[0]->children[0] ?? null;
    $domains = $setup?->children[0] ?? null;

    expect($navigationAfter)->toBe($navigationBefore)
        ->and(array_map(static fn (PublicKnowledgeBaseNavigationItemData $item): string => $item->slug, $guides))->toBe(['guides'])
        ->and($setup?->slug)->toBe('setup')
        ->and($domains?->slug)->toBe('domains');

    foreach ($pathsBefore as $path) {
        $this->get($path)->assertOk();
    }

    $this->get('/docs')->assertOk()->assertSee('Root Article')->assertSee('Child Article')->assertSee('Grandchild Article');
})->with(['self' => 'root', 'direct child' => 'child', 'deeper descendant' => 'grandchild']);

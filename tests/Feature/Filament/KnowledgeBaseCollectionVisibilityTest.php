<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Enums\KnowledgeBaseCollectionVisibility;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\CreateKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\EditKnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

beforeEach(function (): void {
    test()->actingAsAdmin();
});

it('opens a collection with its visibility and keeps it when nothing is changed', function (bool $public): void {
    $collection = KnowledgeBaseCollection::query()->create(['title' => 'Staff handbook', 'slug' => 'staff-handbook', 'key' => 'staff-handbook', 'is_public' => $public]);

    Livewire::test(EditKnowledgeBaseCollection::class, ['record' => $collection->getRouteKey()])
        ->assertSchemaStateSet(['is_public' => $public ? KnowledgeBaseCollectionVisibility::Public : KnowledgeBaseCollectionVisibility::Private])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($collection->refresh()->is_public)->toBe($public);
})->with(['private' => false, 'public' => true]);

it('makes a private collection private and a public one public', function (KnowledgeBaseCollectionVisibility $visibility, bool $public): void {
    Livewire::test(CreateKnowledgeBaseCollection::class)
        ->fillForm(['title' => 'Staff handbook', 'is_public' => $visibility->value])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KnowledgeBaseCollection::query()->sole()->is_public)->toBe($public);
})->with([
    'private' => [KnowledgeBaseCollectionVisibility::Private, false],
    'public' => [KnowledgeBaseCollectionVisibility::Public, true],
]);

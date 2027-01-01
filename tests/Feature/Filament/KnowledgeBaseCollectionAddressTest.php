<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\CreateKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\EditKnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

it('says beside the field that another collection has the address or the key', function (): void {
    test()->actingAsAdmin();
    KnowledgeBaseCollection::query()->create(['title' => 'Opening hours', 'slug' => 'opening-hours', 'key' => 'opening-hours']);

    Livewire::test(CreateKnowledgeBaseCollection::class)
        ->fillForm(['title' => 'Opening hours'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
    Livewire::test(CreateKnowledgeBaseCollection::class)
        ->fillForm(['title' => 'Holiday hours', 'key' => 'opening-hours'])
        ->call('create')
        ->assertHasFormErrors(['key']);

    expect(KnowledgeBaseCollection::query()->count())->toBe(1);
});

it('keeps what somebody else saved in a collection while it was open', function (): void {
    test()->actingAsAdmin();
    $collection = KnowledgeBaseCollection::query()->create(['title' => 'Opening hours', 'slug' => 'opening-hours', 'key' => 'opening-hours']);
    $mine = Livewire::test(EditKnowledgeBaseCollection::class, ['record' => $collection->getKey()]);

    Livewire::test(EditKnowledgeBaseCollection::class, ['record' => $collection->getKey()])
        ->fillForm(['title' => 'When we are open'])->call('save')->assertHasNoFormErrors();
    $mine->fillForm(['description' => 'Each shop, day by day.'])->call('save')->assertHasNoFormErrors();

    expect($collection->refresh())
        ->title->toBe('When we are open')
        ->description->toBe('Each shop, day by day.');
});

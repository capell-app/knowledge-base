<?php

declare(strict_types=1);

use Capell\Admin\Actions\Diagnostics\BuildSiteHealthReportAction;
use Capell\Admin\Data\Diagnostics\DiagnosticCheckData;
use Capell\Admin\Data\Diagnostics\DiagnosticSectionData;
use Capell\Admin\Filament\Pages\SiteHealthPage;
use Capell\KnowledgeBase\Actions\ConfirmKnowledgeBaseCollectionVisibilityAction;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\CreateKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\EditKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\ListKnowledgeBaseCollections;
use Capell\KnowledgeBase\Health\KnowledgeBaseHealthCheck;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\BootsEveryPackageProvider;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

uses(PackagesTestCase::class, BootsEveryPackageProvider::class, CreatesAdminUser::class);

/** A collection from before the date was kept. */
function unconfirmedCollection(string $title, bool $public = true): KnowledgeBaseCollection
{
    $collection = KnowledgeBaseCollection::factory()->createOne(['title' => $title, 'is_public' => $public]);
    KnowledgeBaseCollection::query()->whereKey($collection->getKey())->toBase()->update(['visibility_confirmed_at' => null]);

    return $collection->refresh();
}

/** What Site Health shows, without the checks that pass. */
function visibilityWarning(): ?DiagnosticCheckData
{
    return collect(BuildSiteHealthReportAction::run()->sections())
        ->flatMap(static fn (DiagnosticSectionData $section): array => $section->checks)
        ->first(static fn (DiagnosticCheckData $check): bool => ! $check->passes() && $check->label === __('capell-knowledge-base::generic.health.collection_visibility.label'));
}

it('warns about each public collection nobody has confirmed, and never fails the site for it', function (): void {
    unconfirmedCollection('Staff handbook');
    unconfirmedCollection('Salaries', false);
    KnowledgeBaseCollection::factory()->createOne(['title' => 'New guides']);

    test()->actingAsAdmin();

    $warning = visibilityWarning();

    expect($warning)->not->toBeNull()
        ->and($warning?->fails())->toBeFalse()
        ->and($warning?->detail)->toContain('Staff handbook')->not->toContain('Salaries')->not->toContain('New guides')
        ->and($warning?->fixUrl)->toBe(KnowledgeBaseCollectionResource::getUrl())
        ->and(KnowledgeBaseHealthCheck::passed())->toBeTrue()
        ->and(KnowledgeBaseCollection::query()->where('is_public', true)->count())->toBe(2);

    Livewire::test(SiteHealthPage::class)->assertSee('Staff handbook')->assertDontSee('Salaries');
});

it('names the first ten collections and the number of all of them', function (): void {
    foreach (range(1, 12) as $number) {
        unconfirmedCollection(sprintf('Guide %02d', $number));
    }

    test()->actingAsAdmin();

    expect(visibilityWarning()?->detail)->toContain('12')->toContain('Guide 10')->not->toContain('Guide 11');
});

it('stops warning after the button, which leaves the visibility alone', function (): void {
    test()->actingAsAdmin();
    $collection = unconfirmedCollection('Staff handbook');
    $private = unconfirmedCollection('Salaries', false);

    Livewire::test(ListKnowledgeBaseCollections::class)
        ->assertTableActionHidden('confirmPublic', $private)
        ->callTableAction('confirmPublic', $collection)
        ->assertTableActionHidden('confirmPublic', $collection->refresh());

    expect($collection->is_public)->toBeTrue()
        ->and($collection->visibility_confirmed_at)->not->toBeNull()
        ->and($private->refresh()->visibility_confirmed_at)->toBeNull()
        ->and(visibilityWarning())->toBeNull();
});

it('takes saving the form as the answer, and a new collection as answered', function (): void {
    test()->actingAsAdmin();
    $collection = unconfirmedCollection('Staff handbook');

    Livewire::test(EditKnowledgeBaseCollection::class, ['record' => $collection->getRouteKey()])->call('save')->assertHasNoFormErrors();
    Livewire::test(CreateKnowledgeBaseCollection::class)->fillForm(['title' => 'New guides'])->call('create')->assertHasNoFormErrors();

    expect(KnowledgeBaseCollection::query()->whereNull('visibility_confirmed_at')->count())->toBe(0)
        ->and(visibilityWarning())->toBeNull();
});

it('takes the answer only from somebody who may edit the collection', function (): void {
    $collection = unconfirmedCollection('Staff handbook');
    $visitor = User::factory()->createOne();

    expect(static fn (): bool => ConfirmKnowledgeBaseCollectionVisibilityAction::run($collection, $visitor))->toThrow(AuthorizationException::class)
        ->and($collection->refresh()->visibility_confirmed_at)->toBeNull();
});

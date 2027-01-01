<?php

declare(strict_types=1);

use Capell\Core\Models\EditorScratchDraft;
use Capell\Core\Models\Site;
use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Tests\Support\KnowledgeBaseArticleEditorTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Filament\RegisteredPanel;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(KnowledgeBaseArticleEditorTestCase::class);

beforeEach(function (): void {
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    Site::factory()->withTranslations()->create();
    SeedKnowledgeBaseScreenshotFixtureAction::run();
    $this->article = KnowledgeBaseArticle::query()->where('slug', 'editing-a-published-page')->sole();
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin', 'web'));
    $this->actingAs($user);
    $panel = RegisteredPanel::get('admin');
    $panel->resources([KnowledgeBaseArticleResource::class]);
    Filament::setCurrentPanel($panel);
    Route::name('filament.admin.')->prefix($panel->getPath())->group(static function () use ($panel): void {
        KnowledgeBaseArticleResource::registerRoutes($panel);
    });
});
afterEach(function (): void {
    putenv('CAPELL_SCREENSHOT_FIXTURE');
    putenv('CAPELL_SCREENSHOT_APP_PATH');
});

it('brings a summary back after an interrupted visit, and forgets it once saved', function (): void {
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->set('data.summary', 'Half typed')->call('keepTypedWork');
    $work = EditorScratchDraft::query()->sole();

    $back = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()]);
    $editor = $back->instance();
    assert($editor instanceof EditKnowledgeBaseArticle);
    expect($editor->typedWorkNotice()['work']?->id)->toBe($work->id);
    $back->call('continueTypedWork', $work->id, $work->revision)
        ->assertSet('data.summary', 'Half typed')
        ->call('save')->assertHasNoErrors();

    expect(EditorScratchDraft::query()->count())->toBe(0)
        ->and($this->article->refresh()->summary)->toBe('Half typed');
});

it('asks before continued words replace what a colleague saved', function (): void {
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->set('data.summary', 'Mine')->call('keepTypedWork');
    $work = EditorScratchDraft::query()->sole();
    $this->travel(5)->minutes();
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->set('data.summary', 'Theirs')->call('save')->assertHasNoErrors();

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->assertSet('data.summary', 'Theirs')
        ->call('continueTypedWork', $work->id, $work->revision)
        ->call('save');

    expect($this->article->refresh()->summary)->toBe('Theirs');
});

it('keeps a new article until it is made, also with "create another"', function (): void {
    Livewire::test(CreateKnowledgeBaseArticle::class)
        ->fillForm(['title' => 'Kept title', 'body' => '<p>Kept words.</p>', 'collection_id' => $this->article->collection_id])
        ->call('keepTypedWork')
        ->call('createAnother')->assertHasNoErrors();

    expect(EditorScratchDraft::query()->count())->toBe(0);
});

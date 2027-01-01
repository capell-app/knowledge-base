<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleVersionsRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Tests\Support\KnowledgeBaseArticleEditorTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Filament\RegisteredPanel;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(KnowledgeBaseArticleEditorTestCase::class);

beforeEach(function (): void {
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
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

it('stores a picture just added when the text around it is then given marks as HTML', function (): void {
    Storage::fake('public');
    $id = (string) Str::uuid();
    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->set('componentFileAttachments.data.body.' . $id, UploadedFile::fake()->image('shop.jpg'))
        ->set('data.body', ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => $id, 'src' => '/livewire/preview-file/shop', 'alt' => 'Shop']]]])
        ->mountAction(TestAction::make('edit_html')->schemaComponent('body'));

    $editor->setActionData(['html' => $editor->get('mountedActions.0.data.html') . '<h2 id="install">Install</h2>'])
        ->callMountedAction()->call('save')->assertHasNoErrors();

    expect($this->article->refresh()->currentVersion?->body)->toContain('id="install"')->toContain('alt="Shop"')->not->toContain('preview-file')
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);
});

it('stores a picture in text that replaces held text while somebody else saves', function (): void {
    Storage::fake('public');
    $this->article->currentVersion?->update(['body' => '<h2 id="install">Install</h2>']);
    $id = (string) Str::uuid();
    $mine = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->callAction(TestAction::make('edit_without_formatting')->schemaComponent('formattingNotice'))
        ->set('componentFileAttachments.data.body.' . $id, UploadedFile::fake()->image('shop.jpg'))
        ->set('data.body', ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => $id, 'src' => '/livewire/preview-file/shop', 'alt' => 'Shop']]]]);
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()])
        ->set('data.summary', 'Theirs')->call('save')->assertHasNoErrors();

    $mine->call('save')->assertHasNoErrors();

    expect($this->article->refresh()->currentVersion?->body)->toContain('alt="Shop"')->not->toContain('preview-file');
});

it('holds or opens the text after a save by what was just saved', function (string $before, string $after, bool $isHeld): void {
    $this->article->currentVersion?->update(['body' => $before]);
    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $this->article->getKey()]);

    if (! $isHeld) {
        $editor->callAction(TestAction::make('edit_without_formatting')->schemaComponent('formattingNotice'));
    }

    $editor->callAction(TestAction::make('edit_html')->schemaComponent('body'), ['html' => $after])->call('save')->assertHasNoErrors();

    expect($this->article->refresh()->currentVersion?->body)->toBe($after);
    $isHeld ? $editor->assertFormFieldDisabled('body') : $editor->assertFormFieldEnabled('body');
})->with([
    'marks added' => ['<p>Plain.</p>', '<h2 id="install">Install</h2>', true],
    'marks given up' => ['<h2 id="install">Install</h2>', '<p>Plain.</p>', false],
]);

it('opens an empty text for the next article after one with marks', function (): void {
    Livewire::test(CreateKnowledgeBaseArticle::class)
        ->fillForm(['title' => 'One', 'collection_id' => $this->article->collection_id])
        ->callAction(TestAction::make('edit_html')->schemaComponent('body'), ['html' => '<h2 id="one">One</h2>'])
        ->call('createAnother')->assertHasNoErrors()
        ->assertFormFieldEnabled('body');
});

it('offers the HTML of an earlier version, marks and all', function (): void {
    $body = '<h2 id="install">Install</h2><div class="note"><p>Mind the step.</p></div>';
    $this->article->currentVersion?->update(['body' => $body]);

    Livewire::test(ArticleVersionsRelationManager::class, ['ownerRecord' => $this->article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()->mountTableAction('read_version', $this->article->currentVersion)
        ->assertTableActionDataSet(['html' => $body]);
});

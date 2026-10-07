<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleVersionsRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Packages\PackagesTestCase;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(KnowledgeBaseArticleEditorTestCase::class);

beforeEach(function (): void {
    $this->screenshotEnvironment = [
        'CAPELL_SCREENSHOT_FIXTURE' => getenv('CAPELL_SCREENSHOT_FIXTURE'),
        'CAPELL_SCREENSHOT_APP_PATH' => getenv('CAPELL_SCREENSHOT_APP_PATH'),
    ];
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
});

afterEach(function (): void {
    foreach ($this->screenshotEnvironment as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
});

it('edits the published article HTML without normalisation and loads both history versions', function (): void {
    $article = knowledgeBaseEditorArticle($this);

    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])->assertSuccessful();
    $editor->assertSchemaComponentExists('body', checkComponentUsing: static fn (Component $field): bool => $field instanceof Textarea);
    $editor->assertSeeHtml('fi-fo-textarea');
    Livewire::test(ArticleVersionsRelationManager::class, ['ownerRecord' => $article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()->assertCanSeeTableRecords($article->versions)->assertSee('v1')->assertSee('v2');

    $body = '<h2>A revised guide</h2><p>Review the published page before editing.</p>';
    $editor->set('data.body', $body)->call('save')->assertHasNoFormErrors();
    expect($article->refresh()->currentVersion?->body)->toBe($body);
});

it('preserves an untouched legacy body byte for byte when only the article title changes', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $body = '<h2 id="install">Install</h2><p class="lead"><a href="/docs" title="Docs">Read&nbsp;this</a></p><table class="example"><tr><td>Legacy cell</td></tr></table>';
    $legacy = $article->currentVersion;
    expect($legacy)->not->toBeNull();
    $legacy?->update(['body' => $body]);
    $before = knowledgeBaseEditorPublicBody($article);

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.title', 'Only the title changed')->call('save')->assertHasNoFormErrors();

    expect($article->refresh()->currentVersion?->body)->toBe($body)
        ->and($legacy?->refresh()->body)->toBe($body)
        ->and(knowledgeBaseEditorPublicBody($article))->toBe($before);
});

it('saves an edited article body and sanitises it when rendered publicly', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $body = '<h2 id="revised">Revised guide</h2><p class="lead" onclick="alert(1)">Safe text</p><script>alert(2)</script><a href="javascript:alert(3)">Unsafe link</a><iframe src="https://evil.example"></iframe>';

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.body', $body)->call('save')->assertHasNoFormErrors();

    expect($article->refresh()->currentVersion?->body)->toBe($body);
    $publicBody = knowledgeBaseEditorPublicBody($article);
    expect($publicBody)->toContain('Safe text')->not->toContain('<script')->not->toContain('onclick')
        ->not->toContain('javascript:')->not->toContain('<iframe');
    auth()->logout();
    $this->get('/docs/product-guides/editing-a-published-page')->assertOk()
        ->assertSee('Safe text')->assertDontSee('onclick="alert(1)"', false)
        ->assertDontSee('javascript:alert(3)', false)->assertDontSee('<iframe', false)->assertDontSee('<script>alert(2)', false);
});

function knowledgeBaseEditorArticle(PackagesTestCase $test): KnowledgeBaseArticle
{
    SeedKnowledgeBaseScreenshotFixtureAction::run();
    $article = KnowledgeBaseArticle::query()->where('slug', 'editing-a-published-page')->sole();
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin', 'web'));
    $test->actingAs($user);
    $panel = Filament::getPanel('admin');
    $panel->resources([KnowledgeBaseArticleResource::class]);
    Filament::setCurrentPanel($panel);
    Route::name('filament.admin.')->prefix($panel->getPath())->group(static function () use ($panel): void {
        KnowledgeBaseArticleResource::registerRoutes($panel);
    });

    return $article;
}

function knowledgeBaseEditorPublicBody(KnowledgeBaseArticle $article): string
{
    $public = BuildPublicKnowledgeBaseArticleDataAction::run($article->load(['collection', 'currentVersion', 'relatedArticleLinks']));
    if ($public === null) {
        throw new RuntimeException('Expected a published article.');
    }

    return $public->body->toHtml();
}

abstract class KnowledgeBaseArticleEditorTestCase extends PackagesTestCase
{
    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return array_values([...parent::getPackageProviders($app), KnowledgeBaseServiceProvider::class]);
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);
        CapellCore::forcePackageInstalled(KnowledgeBaseServiceProvider::$packageName);
    }
}

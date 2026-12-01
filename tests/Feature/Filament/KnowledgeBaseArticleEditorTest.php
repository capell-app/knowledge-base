<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleFeedbackRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleVersionsRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Tests\Support\KnowledgeBaseArticleEditorTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\Filament\RegisteredPanel;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
    $panel = RegisteredPanel::get('admin');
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

it('explains inherited visibility and offers only the real eligible public destination', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $collection = $article->collection;
    throw_unless($collection instanceof KnowledgeBaseCollection, RuntimeException::class);
    $collection->update(['is_public' => false]);
    $resource = KnowledgeBaseCollectionResource::class;
    $panel = RegisteredPanel::get('admin');
    $panel->resources([$resource, KnowledgeBaseArticleResource::class]);
    Route::name('filament.admin.')->prefix($panel->getPath())->group(static function () use ($panel, $resource): void {
        $resource::registerRoutes($panel);
    });
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->id])
        ->assertSee(__('capell-knowledge-base::generic.admin.availability.private_collection'))
        ->assertActionHidden('open_public_article')
        ->assertActionVisible('edit_collection')
        ->assertActionHasUrl('edit_collection', $resource::getUrl('edit', ['record' => $collection]));
    $this->get('/docs/product-guides/editing-a-published-page')->assertStatus(404);

    $collection->update(['is_public' => true, 'slug' => 'new-collection']);
    $article->update(['slug' => 'new-article']);
    config()->set('capell-knowledge-base.public_path_prefix', 'support/guides');
    require __DIR__ . '/../../../routes/web.php';
    Route::getRoutes()->refreshNameLookups();
    $path = '/support/guides/new-collection/new-article';
    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->id])
        ->assertActionVisible('open_public_article')
        ->assertActionHasUrl('open_public_article', $path);
    $version = $article->currentVersion;
    throw_unless($version instanceof KnowledgeBaseArticleVersion, RuntimeException::class);
    $this->get($path)->assertOk()->assertSee($version->title);

    foreach ([KnowledgeBaseArticleStatus::Draft, KnowledgeBaseArticleStatus::Archived] as $status) {
        $article->update(['status' => $status]);
        Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->id])
            ->assertActionHidden('open_public_article')
            ->assertSee(__('capell-knowledge-base::generic.admin.availability.' . $status->value));
        $this->get($path)->assertStatus(404);
    }

    $user = User::factory()->create();
    $this->actingAs($user);
    $page = new EditKnowledgeBaseArticle;
    expect(fn () => $page->mount($article->id))->toThrow(ModelNotFoundException::class);
});

it('reviews private comments through the article feedback table and filters the queue', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $feedback = KnowledgeBaseArticleFeedback::factory()->for($article, 'article')->create(['comment' => '<script>privateFeedback()</script>']);
    $foreignFeedback = KnowledgeBaseArticleFeedback::factory()->create();

    $manager = Livewire::test(ArticleFeedbackRelationManager::class, ['ownerRecord' => $article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()
        ->assertCanSeeTableRecords([$feedback])
        ->assertCanNotSeeTableRecords([$foreignFeedback])
        ->assertSee('&lt;script&gt;privateFeedback()&lt;/script&gt;', false)
        ->assertDontSee('<script>privateFeedback()</script>', false)
        ->callTableAction('reject_feedback', $feedback)
        ->assertHasNoTableActionErrors();

    expect($feedback->refresh()->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Rejected);
    $manager->filterTable('moderation_status', 'pending')->assertCanNotSeeTableRecords([$feedback]);
    $manager->filterTable('moderation_status', 'rejected')->assertCanSeeTableRecords([$feedback]);
    $manager->callTableAction('approve_feedback', $feedback)->assertHasNoTableActionErrors();

    expect($feedback->refresh()->moderation_status)->toBe(KnowledgeBaseFeedbackModerationStatus::Approved);

    auth()->logout();
    $this->get('/docs/product-guides/editing-a-published-page')->assertOk()
        ->assertDontSee('privateFeedback()', false)
        ->assertDontSee('moderation_status', false)
        ->assertDontSee('moderated_at', false);
});

<?php

declare(strict_types=1);

use Capell\Admin\Filament\Components\Forms\Editor\RichEditor;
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
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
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

it('edits the published article in the text editor and loads both history versions', function (): void {
    $article = knowledgeBaseEditorArticle($this);

    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])->assertSuccessful();
    $editor->assertSchemaComponentExists('body', checkComponentUsing: static fn (Component $field): bool => $field instanceof RichEditor);
    Livewire::test(ArticleVersionsRelationManager::class, ['ownerRecord' => $article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()->assertCanSeeTableRecords($article->versions)->assertSee('v1')->assertSee('v2');

    $body = '<h2>A revised guide</h2><p>Review the published page before editing.</p>';
    $editor->set('data.body', $body)->call('save')->assertHasNoFormErrors();
    expect($article->refresh()->currentVersion?->body)->toBe($body);
});

it('keeps every kind of text exactly as it was when somebody opens an article and only saves', function (string $body): void {
    $article = knowledgeBaseEditorArticle($this);
    $article->currentVersion?->update(['body' => $body]);
    $before = knowledgeBaseEditorPublicBody($article);

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->callAction('save')->assertHasNoFormErrors();

    expect($article->refresh()->currentVersion?->version)->toBe('v3')
        ->and($article->currentVersion?->body)->toBe($body)
        ->and(knowledgeBaseEditorPublicBody($article))->toBe($before);
})->with([
    'headings' => ['<h2 id="start">Start</h2><h3>Then</h3><h4>Last</h4>'],
    'lists' => ["<ul>\n    <li>One<ol start=\"3\"><li>Inner</li></ol></li>\n</ul>"],
    'links' => ['<p><a href="/docs" title="Docs" rel="nofollow">Read</a> <a href="mailto:a@example.com">Write</a></p>'],
    'table' => ['<table class="prices"><thead><tr><th scope="col">Item</th></tr></thead><tbody><tr><td colspan="2">Bread</td></tr></tbody></table>'],
    'code' => ["<pre><code class=\"language-php\">if (\$a &lt; 2) {\n    echo 1;\n}</code></pre><p><kbd>Ctrl</kbd></p>"],
    'pictures' => ['<figure><img src="/photo.jpg" alt="A photo" width="400"><figcaption>Our shop</figcaption></figure>'],
    'notes' => ['<div class="note"><p>Mind the step.</p></div><dl><dt>Till</dt><dd>Where the money is.</dd></dl>'],
]);

it('holds text the editor cannot keep in full, and only such text', function (string $body, bool $isHeld): void {
    $article = knowledgeBaseEditorArticle($this);
    $article->currentVersion?->update(['body' => $body]);
    $notice = __('capell-knowledge-base::generic.admin.editor.formatting_title');

    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()]);
    $isHeld
        ? $editor->assertSee($notice)->assertFormFieldDisabled('body')
        : $editor->assertDontSee($notice)->assertFormFieldEnabled('body');
})->with([
    'jump marks' => ['<h2 id="install">Install</h2>', true],
    'ordinary text' => ['<h2>Install</h2><p><b>Now</b></p><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>b</td></tr></tbody></table>', false],
]);

it('opens held text for typing only once somebody gives the formatting up', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $body = '<h2 id="install">Install</h2><div class="note"><p>Mind the step.</p></div>';
    $article->currentVersion?->update(['body' => $body]);

    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.title', 'Another title')->callAction('save')->assertHasNoFormErrors();
    expect($article->refresh()->currentVersion?->body)->toBe($body);

    $editor->assertFormFieldDisabled('body')
        ->callAction(TestAction::make('edit_without_formatting')->schemaComponent('formattingNotice'))
        ->assertFormFieldEnabled('body')
        ->assertDontSee(__('capell-knowledge-base::generic.admin.editor.formatting_title'))
        ->fillForm(['body' => '<h2>Install</h2><p>Mind the last step.</p>'])
        ->callAction('save')->assertHasNoFormErrors();
    expect($article->refresh()->currentVersion?->body)->toBe('<h2>Install</h2><p>Mind the last step.</p>');
});

it('keeps the marks of held text that is changed as HTML', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $body = '<h2 id="install">Install</h2><p class="lead">Start here.</p>';
    $article->currentVersion?->update(['body' => $body]);
    $changed = str_replace('Start', 'Begin', $body);

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->mountAction(TestAction::make('edit_html')->schemaComponent('formattingNotice'))
        ->assertSchemaStateSet(['html' => $body])
        ->setActionData(['html' => $changed])
        ->callMountedAction()
        ->assertFormFieldDisabled('body')
        ->callAction('save')->assertHasNoFormErrors();

    expect($article->refresh()->currentVersion?->body)->toBe($changed);
});

it('opens the closed part of the form when the slug in it is taken', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $other = KnowledgeBaseArticle::factory()->create(['collection_id' => $article->collection_id]);

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.slug', $other->slug)->callAction('save')
        ->assertHasFormErrors(['slug'])
        ->assertDispatched('form-validation-error');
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

it('saves text written as HTML in full and sanitises it when rendered publicly', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $body = '<h2 id="revised">Revised guide</h2><p class="lead" onclick="alert(1)">Safe text</p><script>alert(2)</script><a href="javascript:alert(3)">Unsafe link</a><iframe src="https://evil.example"></iframe>';

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->callAction(TestAction::make('edit_html')->schemaComponent('body'), ['html' => $body])
        ->call('save')->assertHasNoFormErrors();

    expect($article->refresh()->currentVersion?->body)->toBe($body);
    $publicBody = knowledgeBaseEditorPublicBody($article);
    expect($publicBody)->toContain('Safe text')->not->toContain('<script')->not->toContain('onclick')
        ->not->toContain('javascript:')->not->toContain('<iframe');
    auth()->logout();
    $this->get('/docs/product-guides/editing-a-published-page')->assertOk()
        ->assertSee('Safe text')->assertDontSee('onclick="alert(1)"', false)
        ->assertDontSee('javascript:alert(3)', false)->assertDontSee('<iframe', false)->assertDontSee('<script>alert(2)', false);
});

it('keeps what is written after a first save on the same screen', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $editor = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()]);

    $editor->set('data.body', '<p>The first save.</p>')->call('save')->assertHasNoErrors();
    $editor->set('data.body', '<p>The second save.</p>')->call('save')->assertHasNoErrors();

    expect($article->refresh()->currentVersion?->body)->toBe('<p>The second save.</p>');
});

it('keeps what somebody else saved meanwhile, and asks when both changed the text', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $mine = Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()]);

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.body', '<p>What the other person wrote.</p>')->call('save')->assertHasNoErrors();

    // Another field: both changes stay.
    $mine->set('data.summary', 'My summary.')->call('save')->assertHasNoErrors();
    expect($article->refresh()->currentVersion?->body)->toBe('<p>What the other person wrote.</p>')
        ->and($article->currentVersion?->summary)->toBe('My summary.');

    Livewire::test(EditKnowledgeBaseArticle::class, ['record' => $article->getKey()])
        ->set('data.body', '<p>Another version.</p>')->call('save')->assertHasNoErrors();

    // The same field: nothing is replaced until the person has answered, and the text stays on the screen.
    $mine->set('data.body', '<p>My text.</p>')->call('save')->assertNotified()->assertSchemaStateSet(['body' => '<p>My text.</p>']);
    expect($article->refresh()->currentVersion?->body)->toBe('<p>Another version.</p>');

    $mine->call('saveMineAnyway', $mine->id())->assertHasNoErrors();
    expect($article->refresh()->currentVersion?->body)->toBe('<p>My text.</p>')
        ->and($article->versions()->where('body', '<p>Another version.</p>')->exists())->toBeTrue();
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

it('shows the words of an earlier version', function (): void {
    $article = knowledgeBaseEditorArticle($this);
    $earlier = $article->versions()->where('version', 'v1')->sole();

    $history = Livewire::test(ArticleVersionsRelationManager::class, ['ownerRecord' => $article, 'pageClass' => EditKnowledgeBaseArticle::class])
        ->loadTable()
        ->mountTableAction('read_version', $earlier)
        ->assertTableActionDataSet(['title' => $earlier->title]);

    expect(json_encode($history->get('mountedActions.0.data.body')))->toContain(strip_tags((string) $earlier->body));
});

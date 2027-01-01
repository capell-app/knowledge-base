<?php

declare(strict_types=1);

use Capell\Core\Contracts\PublicRead\PublicPageReadEligibility;
use Capell\Core\Contracts\Rendering\FrontendResourceContributor;
use Capell\Core\Data\PublicRead\PublicPageReadCandidateData;
use Capell\Core\Data\Rendering\Assets\FrontendResourceContributionData;
use Capell\Core\Data\Rendering\Assets\FrontendResourceData;
use Capell\Core\Data\Rendering\FrontendResourceContextData;
use Capell\Core\Support\PublicRead\PublicPageReadEligibilityRegistry;
use Capell\Frontend\Data\Assets\PublicResourceSourceData;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('renders frontend resource contributions on both standalone public pages', function (): void {
    app()->instance('knowledge-base-test-resources', new class implements FrontendResourceContributor
    {
        public function resources(FrontendResourceContextData $context): array
        {
            expect($context->page)->toBeNull();

            return [new FrontendResourceContributionData(FrontendResourceData::style(
                'test/knowledge-base:theme',
                'test/knowledge-base',
                new PublicResourceSourceData('build/knowledge-base-theme.css'),
            ))];
        }
    });
    app()->tag('knowledge-base-test-resources', FrontendResourceContributor::TAG);

    Artisan::call('capell:knowledge-base-demo', ['--sites' => 'Demo Site', '--languages' => 'en']);

    foreach (['/docs', '/docs/getting-started/installing-capell'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('rel="stylesheet"', false)
            ->assertSee('/build/knowledge-base-theme.css', false)
            ->assertDontSee('field_path', false)
            ->assertDontSee('signed', false);
    }
});

it('renders the seeded demo content through the public knowledge base routes', function (): void {
    expect(Artisan::call('capell:knowledge-base-demo', [
        '--sites' => 'Demo Site',
        '--languages' => 'en',
    ]))->toBe(Command::SUCCESS);

    $this->get('/docs')
        ->assertOk()
        ->assertSee('Getting Started')
        ->assertSee('Installing Capell');

    $this->get('/docs/getting-started/installing-capell')
        ->assertOk()
        ->assertSee('Installing Capell')
        ->assertSee('Run the installer, create the first admin account, and open the admin dashboard.', false);

    $this->get('/docs/llms.txt')
        ->assertOk()
        ->assertSee('## Installing Capell', false)
        ->assertSee('- URL: /docs/getting-started/installing-capell', false)
        ->assertSee('Run the installer, create the first admin account, and open the admin dashboard.', false);
});

it('registers public knowledge base routes', function (): void {
    expect(Route::has('capell-knowledge-base.index'))->toBeTrue()
        ->and(Route::has('capell-knowledge-base.ai-output'))->toBeTrue()
        ->and(Route::has('capell-knowledge-base.article'))->toBeTrue()
        ->and(Route::has('capell-knowledge-base.article.feedback'))->toBeTrue();
});

it('throttles the public article feedback route', function (): void {
    $route = Route::getRoutes()->getByName('capell-knowledge-base.article.feedback');

    expect($route?->gatherMiddleware())->toContain('throttle:30,1')
        ->and(knowledgeBaseCsrfMiddleware($route))->toBe([]);
});

it('can use the Capell frontend route middleware stack when frontend is available', function (): void {
    $route = Route::getRoutes()->getByName('capell-knowledge-base.index');
    $middleware = $route?->gatherMiddleware() ?? [];

    expect($middleware)
        ->toContain('web', 'frontend.maintenance', 'frontend.anonymous_cacheable_render')
        ->and($route?->excludedMiddleware())->toContain('frontend.resolve');
});

it('renders public navigation and articles without authoring internals', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
        description: 'Install and configure the product.',
    ));
    $childCollection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Operations',
        parent: $collection,
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<h2>Install</h2><p>Run the installer.</p>',
        summary: 'Install safely.',
        status: KnowledgeBaseArticleStatus::Published,
    ));
    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $childCollection,
        title: 'Cache Checklist',
        body: '<p>Review cache tags.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Draft Article',
        body: '<p>Draft content.</p>',
        status: KnowledgeBaseArticleStatus::Draft,
    ));

    $indexResponse = $this->get('/docs');
    $articleResponse = $this->get('/docs/getting-started/install-capell');
    $aiOutputResponse = $this->get('/docs/llms.txt');

    $indexResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-cache, public')
        ->assertHeader('ETag')
        ->assertSee('Knowledge base')
        ->assertSee('Getting Started')
        ->assertSee('Install Capell')
        ->assertSee('Operations')
        ->assertSee('Cache Checklist')
        ->assertDontSee('Draft Article');

    $articleResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-cache, public')
        ->assertHeader('ETag')
        ->assertSee('Install Capell')
        ->assertSee('Run the installer.', false)
        ->assertDontSee('readers found this helpful')
        ->assertDontSee('Draft Article')
        ->assertDontSee('author_type', false)
        ->assertDontSee('author_id', false)
        ->assertDontSee('model_id', false)
        ->assertDontSee('field_path', false)
        ->assertDontSee('capell-app/knowledge-base', false)
        ->assertDontSee('Filament', false)
        ->assertDontSee('signed', false);

    $aiOutputResponse
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('Cache-Control', 'no-cache, public')
        ->assertHeader('ETag')
        ->assertSee('# Knowledge base', false)
        ->assertSee('## Install Capell', false)
        ->assertSee('- URL: /docs/getting-started/install-capell', false)
        ->assertSee('Run the installer.', false)
        ->assertDontSee('Draft Article')
        ->assertDontSee('author_type', false)
        ->assertDontSee('field_path', false)
        ->assertDontSee('Filament', false);
});

it('records public article feedback without exposing raw visitor identifiers', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Run the installer.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $this
        ->from('https://attacker.example/collect')
        ->post('/docs/getting-started/install-capell/feedback', [
            'helpful' => '0',
            'comment' => 'Needs more detail.',
        ])
        ->assertRedirect('/docs/getting-started/install-capell#knowledge-base-feedback-sent')
        ->assertSessionMissing('knowledge_base_feedback_status');

    $feedback = KnowledgeBaseArticleFeedback::query()->firstOrFail();

    expect($feedback->helpful)->toBeFalse()
        ->and($feedback->comment)->toBe('Needs more detail.')
        ->and($feedback->visitor_hash)->not->toBeNull()
        ->and($feedback->visitor_hash)->not->toBe('127.0.0.1');
});

it('accepts cache-safe feedback forms without a CSRF token', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Run the installer.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $this
        ->withMiddleware()
        ->from('/docs/getting-started/install-capell')
        ->post('/docs/getting-started/install-capell/feedback', [
            'helpful' => '1',
        ])
        ->assertRedirect('/docs/getting-started/install-capell#knowledge-base-feedback-sent');
});

it('updates repeat public article feedback instead of stuffing duplicate votes', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Run the installer.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $first = $this
        ->from('/docs/getting-started/install-capell')
        ->post('/docs/getting-started/install-capell/feedback', [
            'helpful' => '0',
            'comment' => 'Needs more detail.',
        ])
        ->assertRedirect('/docs/getting-started/install-capell#knowledge-base-feedback-sent');

    $token = $first->getCookie('capell_kb_feedback_visitor')?->getValue();
    expect($token)->toBeString();
    throw_unless(is_string($token), LogicException::class, 'Expected the visitor cookie.');

    $this
        ->withCookie('capell_kb_feedback_visitor', $token)
        ->from('/docs/getting-started/install-capell')
        ->post('/docs/getting-started/install-capell/feedback', [
            'helpful' => '1',
            'comment' => 'The update helped.',
        ])
        ->assertRedirect('/docs/getting-started/install-capell#knowledge-base-feedback-sent');

    $feedback = KnowledgeBaseArticleFeedback::query()->firstOrFail();

    expect(KnowledgeBaseArticleFeedback::query()->count())->toBe(1)
        ->and($feedback->helpful)->toBeTrue()
        ->and($feedback->comment)->toBe('The update helped.');
});

it('does not render private collections or draft articles through public routes', function (): void {
    $privateCollection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Private Docs',
        isPublic: false,
    ));
    $publicCollection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Public Docs',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $privateCollection,
        title: 'Private Article',
        body: '<p>Private body.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $publicCollection,
        title: 'Draft Article',
        body: '<p>Draft body.</p>',
        status: KnowledgeBaseArticleStatus::Draft,
    ));

    $this->get('/docs/private-docs/private-article')->assertNotFound();
    $this->get('/docs/public-docs/draft-article')->assertNotFound();
    $this->get('/docs')
        ->assertOk()
        ->assertDontSee('Private Article')
        ->assertDontSee('Draft Article');
});

it('finds only public knowledge base articles for frontend rendering', function (): void {
    $privateCollection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Private Docs',
        isPublic: false,
    ));
    $publicCollection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Public Docs',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $privateCollection,
        title: 'Private Article',
        body: '<p>Private body.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $publicCollection,
        title: 'Draft Article',
        body: '<p>Draft body.</p>',
        status: KnowledgeBaseArticleStatus::Draft,
    ));
    $publishedArticle = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $publicCollection,
        title: 'Published Article',
        body: '<p>Published body.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $foundArticle = FindPublicKnowledgeBaseArticleAction::run('public-docs', 'published-article');

    expect($foundArticle?->is($publishedArticle))->toBeTrue()
        ->and($foundArticle?->relationLoaded('collection'))->toBeTrue()
        ->and($foundArticle?->relationLoaded('currentVersion'))->toBeTrue()
        ->and(FindPublicKnowledgeBaseArticleAction::run('private-docs', 'private-article'))->toBeNull()
        ->and(FindPublicKnowledgeBaseArticleAction::run('public-docs', 'draft-article'))->toBeNull();
});

it('styles public headings and rich article lists without a typography plugin', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides'));
    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Publishing checklist',
        body: '<h2>Before publishing</h2><p>Review the changes.</p><ul><li>Check links</li></ul><ol><li>Publish</li></ol>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    foreach (['/docs', '/docs/guides/publishing-checklist'] as $path) {
        $response = $this->get($path)->assertOk();
        $html = (string) $response->getContent();
        expect($html)->not->toContain('prose')
            ->toContain('text-3xl', 'font-semibold', 'dark:text-slate-50');
    }

    $this->get('/docs')->assertSee('list-disc', false)->assertSee('text-2xl', false);
    $this->get('/docs/guides/publishing-checklist')
        ->assertSee('[&_h2]:text-2xl', false)
        ->assertSee('[&_ul]:list-disc', false)
        ->assertSee('[&_ol]:list-decimal', false)
        ->assertSee('<h2>Before publishing</h2>', false)
        ->assertDontSee('wire:snapshot', false);
});

/**
 * The request forgery middleware left in the route's effective pipeline once its groups and exclusions are resolved.
 *
 * @return list<string>
 */
function knowledgeBaseCsrfMiddleware(?Illuminate\Routing\Route $route): array
{
    if (! $route instanceof Illuminate\Routing\Route) {
        return ['route not registered'];
    }

    return array_values(array_filter(
        resolve(Router::class)->gatherRouteMiddleware($route),
        static fn (mixed $middleware): bool => is_string($middleware) && is_a(explode(':', $middleware)[0], PreventRequestForgery::class, true),
    ));
}

it('refuses feedback for an article that is not published or an invalid vote', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Run the installer.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Draft Notes',
        body: '<p>Not ready.</p>',
        status: KnowledgeBaseArticleStatus::Draft,
    ));

    $this->post('/docs/getting-started/draft-notes/feedback', ['helpful' => '1'])->assertNotFound();
    $this->post('/docs/getting-started/missing-article/feedback', ['helpful' => '1'])->assertNotFound();
    $this->post('/docs/getting-started/install-capell/feedback', ['helpful' => 'maybe'])->assertSessionHasErrors('helpful');

    expect(KnowledgeBaseArticleFeedback::query()->count())->toBe(0);
});

it('serves the same article to every visitor so a shared cache can keep it', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(
        title: 'Getting Started',
    ));

    CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Run the installer.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $this->post('/docs/getting-started/install-capell/feedback', ['helpful' => '1']);

    $this->withSession(['knowledge_base_feedback_status' => 'Visitor-only message'])
        ->get('/docs/getting-started/install-capell')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-cache, public')
        ->assertDontSee('name="_token"', false)
        ->assertDontSee((string) csrf_token(), false)
        ->assertDontSee('Visitor-only message')
        ->assertSee('id="knowledge-base-feedback-sent"', false)
        ->assertSee('Thanks for your feedback.');
});

it('shows an article at one address and sends other spellings of it there', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Members'));
    $article = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Price list',
        body: '<p>Trade prices for members.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    // MySQL finds the article by another letter case; the lookup is replaced so every database does here.
    $article->load(['collection', 'currentVersion']);

    app()->instance(FindPublicKnowledgeBaseArticleAction::class, new readonly class($article)
    {
        public function __construct(private KnowledgeBaseArticle $article) {}

        public function handle(): KnowledgeBaseArticle
        {
            return $this->article;
        }
    });

    $this->get('/docs/Members/PRICE-list?from=mail')
        ->assertMovedPermanently()
        ->assertRedirect('/docs/members/price-list?from=mail')
        ->assertDontSee('Trade prices for members.');
    $this->get('/docs/members/price-list')->assertOk()->assertSee('Trade prices for members.');
});

it('leaves articles out of its public lists that a stranger may not read', function (): void {
    // Core refuses everything while it cannot read when its rules last changed, so its table is needed here.
    (require InstalledVersions::getInstallPath('capell-app/core') . '/database/migrations/2026_11_03_000001_create_public_read_eligibility_state_table.php')->up();
    foreach (['Members' => 'Trade prices for members.', 'Guides' => 'Opening hours for everyone.'] as $title => $body) {
        CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
            collection: CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: $title)),
            title: $title . ' handbook',
            body: '<p>' . $body . '</p>',
            summary: $body,
            status: KnowledgeBaseArticleStatus::Published,
        ));
    }

    resolve(PublicPageReadEligibilityRegistry::class)->register(new class implements PublicPageReadEligibility
    {
        public function key(): string
        {
            return 'knowledge-base-members-test';
        }

        public function isPubliclyReadable(PublicPageReadCandidateData $candidate): bool
        {
            return ! str_ends_with($candidate->url, '/docs/members/members-handbook');
        }

        public function arePubliclyReadable(array $candidates): array
        {
            return array_map($this->isPubliclyReadable(...), $candidates);
        }
    });

    foreach (['/docs/llms.txt', '/docs'] as $list) {
        $this->get($list)->assertOk()
            ->assertSee('Opening hours for everyone.')
            ->assertDontSee('Trade prices for members.')
            ->assertDontSee('Members handbook');
    }
});

it('gives search engines the summary of an article as its description', function (): void {
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Guides'));

    foreach (['Opening hours' => 'When we are open, "bank holidays" too.', 'Parking' => null] as $title => $summary) {
        CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
            collection: $collection,
            title: $title,
            body: '<p>Words.</p>',
            summary: $summary,
            status: KnowledgeBaseArticleStatus::Published,
        ));
    }

    $this->get('/docs/guides/opening-hours')->assertOk()
        ->assertSeeInOrder(['name="description"', 'content="When we are open, &quot;bank holidays&quot; too."'], false);
    $this->get('/docs/guides/parking')->assertOk()->assertDontSee('name="description"', false);
});

<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use PHPUnit\Framework\Assert;

uses(KnowledgeBaseTestCase::class);

function withKnowledgeBaseScreenshotFixtureEnvironment(Closure $callback): void
{
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    putenv('APP_ENV=testing');

    try {
        $callback();
    } finally {
        putenv('CAPELL_SCREENSHOT_FIXTURE');
        putenv('CAPELL_SCREENSHOT_APP_PATH');
        putenv('APP_ENV');
    }
}

it('seeds one published article with deterministic version history for the disposable screenshot app', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        $first = SeedKnowledgeBaseScreenshotFixtureAction::run();
        $second = SeedKnowledgeBaseScreenshotFixtureAction::run();

        expect($second->getKey())->toBe($first->getKey())
            ->and(KnowledgeBaseArticle::query()->count())->toBe(5)
            ->and(KnowledgeBaseArticle::query()->orderBy('id')->value('id'))->toBe($first->getKey())
            ->and($second->status)->toBe(KnowledgeBaseArticleStatus::Published)
            ->and($second->versions()->count())->toBe(2)
            ->and($second->currentVersion?->version)->toBe('v2');
    });
});

it('refuses to seed outside the explicit disposable screenshot environment', function (): void {
    expect(fn (): KnowledgeBaseArticle => SeedKnowledgeBaseScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

it('captures the public article that the screenshot fixture actually publishes', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        $article = SeedKnowledgeBaseScreenshotFixtureAction::run();
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/docs/screenshots.json'), true, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsArray($manifest);
        $entries = $manifest['entries'];
        Assert::assertIsArray($entries);
        $entry = collect($entries)->firstWhere('id', 'knowledge-base-public-article');
        Assert::assertIsArray($entry);
        $path = route('capell-knowledge-base.article', [
            'collectionSlug' => $article->collection->slug,
            'articleSlug' => $article->slug,
        ], false);

        expect($entry['url'])->toBe($path)->and($entry['target'])->toBe($path);
        $this->get($path)->assertOk()->assertSee('Review before you publish');
    });
});

it('publishes reader facing collection copy without screenshot terminology', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        SeedKnowledgeBaseScreenshotFixtureAction::run();
        $this->get('/docs')->assertOk()
            ->assertSee('Practical guidance for editing, publishing and managing your site.')
            ->assertDontSee('Deterministic')->assertDontSee('screenshot')->assertDontSee('fixture');
    });
});

it('renders complete article typography without public record internals', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        SeedKnowledgeBaseScreenshotFixtureAction::run();
        $response = $this->get('/docs/product-guides/editing-a-published-page')->assertOk();
        $html = $response->getContent();
        Assert::assertIsString($html);
        if ($html === '') {
            throw new RuntimeException('Expected rendered Knowledge Base article HTML.');
        }
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $dom = new DOMXPath($document);

        foreach (['h2', 'ol/li', 'ul/li', 'pre/code', 'a[@href="/docs"]'] as $element) {
            $elements = $dom->query('//article//' . $element);
            Assert::assertInstanceOf(DOMNodeList::class, $elements);
            expect($elements->length)->toBeGreaterThan(0);
        }

        $response->assertDontSee('screenshot')->assertDontSee('fixture')
            ->assertDontSee('current_version_id')->assertDontSee('collection_id')
            ->assertDontSee('author_id')->assertDontSee('wire:snapshot', false);
    });
});

it('fills the viewport on both standalone public documentation pages', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        SeedKnowledgeBaseScreenshotFixtureAction::run();

        foreach (['/docs', '/docs/product-guides/editing-a-published-page'] as $path) {
            $response = $this->get($path)->assertOk();
            $html = $response->getContent();
            Assert::assertIsString($html);
            if ($html === '') {
                throw new RuntimeException('Expected rendered Knowledge Base page HTML.');
            }
            $document = new DOMDocument;
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $dom = new DOMXPath($document);
            expect($dom->query('//body[contains(concat(" ", @class, " "), " min-h-screen ") and contains(@class, "dark:bg-slate-950")]'))->toHaveCount(1);
        }
    });
});

it('selects the published article and waits for its actual version history instead of the first edit form', function (): void {
    $contents = file_get_contents(dirname(__DIR__, 3) . '/docs/screenshots.json');
    Assert::assertIsString($contents);
    $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    Assert::assertIsArray($manifest);
    Assert::assertIsArray($manifest['entries']);
    $entry = collect($manifest['entries'])->firstWhere('id', 'knowledge-base-article-edit-version-history');
    Assert::assertIsArray($entry);
    $history = '[wire\\:key$="ArticleVersionsRelationManager"]';
    $table = $history . ' table:has(.fi-ta-row:has-text("v1")):has(.fi-ta-row:has-text("v2"))';

    expect($entry['url'])->toBe('/knowledge-base/articles/knowledge-base-articles')
        ->and($entry['beforeWait'])->toBe([
            ['type' => 'click', 'selector' => 'a:has-text("Editing a published page")'],
            ['type' => 'click', 'selector' => '[role="tab"]:has-text("Version history")'],
            ['type' => 'scrollIntoView', 'selector' => $history],
            ['type' => 'waitFor', 'selector' => $history . ' .fi-ta-row:has-text("v1")'],
            ['type' => 'waitFor', 'selector' => $history . ' .fi-ta-row:has-text("v2")'],
            ['type' => 'scrollIntoView', 'selector' => $table],
        ])
        ->and($entry['waitFor'])->toBe($table);
});

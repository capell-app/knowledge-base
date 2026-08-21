<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use RuntimeException;

final class SeedKnowledgeBaseScreenshotFixtureAction
{
    private const string CollectionKey = 'capell-screenshot-record-state';

    private const string ArticleSlug = 'editing-a-published-page';

    public static function run(): KnowledgeBaseArticle
    {
        self::assertDisposableScreenshotEnvironment();

        return (new KnowledgeBaseCollection)->getConnection()->transaction(static function (): KnowledgeBaseArticle {
            $collection = KnowledgeBaseCollection::query()->updateOrCreate(
                ['key' => self::CollectionKey],
                [
                    'parent_id' => null,
                    'title' => 'Product guides',
                    'slug' => 'product-guides',
                    'description' => 'Deterministic record state for the screenshot queue.',
                    'sort_order' => 0,
                    'is_public' => true,
                ],
            );

            $article = KnowledgeBaseArticle::query()->updateOrCreate(
                ['collection_id' => $collection->getKey(), 'slug' => self::ArticleSlug],
                [
                    'title' => 'Editing a published page',
                    'summary' => 'Review the current version before publishing a revision.',
                    'status' => KnowledgeBaseArticleStatus::Published,
                    'search_weight' => 80,
                    'is_ai_readable' => true,
                    'published_at' => now()->subDay(),
                ],
            );

            KnowledgeBaseArticleVersion::query()->updateOrCreate(
                ['article_id' => $article->getKey(), 'version' => 'v1'],
                [
                    'title' => 'Editing a published page',
                    'summary' => 'Initial publishing guidance.',
                    'body' => '<p>Start with a clear page goal before editing content.</p>',
                    'author_type' => null,
                    'author_id' => null,
                    'published_at' => now()->subDays(2),
                ],
            );

            $currentVersion = KnowledgeBaseArticleVersion::query()->updateOrCreate(
                ['article_id' => $article->getKey(), 'version' => 'v2'],
                [
                    'title' => 'Editing a published page',
                    'summary' => 'Review the current version before publishing a revision.',
                    'body' => '<h2>Review before you publish</h2><p>Use the version history to compare approved changes before publishing.</p>',
                    'author_type' => null,
                    'author_id' => null,
                    'published_at' => now()->subDay(),
                ],
            );

            $article->forceFill(['current_version_id' => $currentVersion->getKey()])->save();

            return $article->refresh()->load('currentVersion');
        });
    }

    private static function assertDisposableScreenshotEnvironment(): void
    {
        $configuredAppPath = getenv('CAPELL_SCREENSHOT_APP_PATH');
        $basePath = realpath(base_path());
        $appPath = is_string($configuredAppPath) ? realpath($configuredAppPath) : false;

        throw_unless(
            self::isLocalOrTestingEnvironment()
                && in_array(getenv('CAPELL_SCREENSHOT_FIXTURE'), ['1', 'true', 'record-state'], true)
                && is_string($basePath)
                && is_string($appPath)
                && $basePath === $appPath,
            RuntimeException::class,
            'Knowledge Base screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }

    private static function isLocalOrTestingEnvironment(): bool
    {
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        return in_array($environment, ['local', 'testing'], true);
    }
}

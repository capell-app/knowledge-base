<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\ScreenshotFixtures\FixtureState;
use RuntimeException;

final class SeedKnowledgeBaseScreenshotFixtureAction
{
    private const string CollectionKey = 'capell-screenshot-record-state';

    private const string ArticleSlug = 'editing-a-published-page';

    public static function run(): KnowledgeBaseArticle
    {
        self::assertDisposableScreenshotEnvironment();

        require_once (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/scripts/screenshots/FixtureState.php';
        FixtureState::boot();

        return (new KnowledgeBaseCollection)->getConnection()->transaction(static function (): KnowledgeBaseArticle {
            $collection = KnowledgeBaseCollection::query()->updateOrCreate(
                ['key' => self::CollectionKey],
                [
                    'parent_id' => null,
                    'title' => 'Product guides',
                    'slug' => 'product-guides',
                    'description' => __('capell-knowledge-base::generic.demo.collection_description'),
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
                    'body' => __('capell-knowledge-base::generic.demo.published_page_body'),
                    'author_type' => null,
                    'author_id' => null,
                    'published_at' => now()->subDay(),
                ],
            );

            $article->forceFill(['current_version_id' => $currentVersion->getKey()])->save();

            self::seedSupportingArticles(self::integerKey($collection->getKey()));

            return $article->refresh()->load('currentVersion');
        });
    }

    /**
     * Supporting articles demonstrate publication states alongside the versioned
     * guide; capture selection uses its title rather than the table sort order.
     */
    private static function seedSupportingArticles(int $collectionId): void
    {
        $articles = [
            ['inviting-editors-to-a-site', 'Inviting editors to a site', 'Give teammates the right access in a few steps.', KnowledgeBaseArticleStatus::Published, 70],
            ['scheduling-a-content-release', 'Scheduling a content release', 'Plan publishing windows and review them before go-live.', KnowledgeBaseArticleStatus::Published, 60],
            ['restoring-an-earlier-revision', 'Restoring an earlier revision', 'Roll a page back safely when an update needs undoing.', KnowledgeBaseArticleStatus::Draft, 50],
            ['legacy-media-import', 'Importing media from the legacy library', 'Superseded guidance kept for reference.', KnowledgeBaseArticleStatus::Archived, 10],
        ];

        foreach ($articles as $index => [$slug, $title, $summary, $status, $weight]) {
            $article = KnowledgeBaseArticle::query()->updateOrCreate(
                ['collection_id' => $collectionId, 'slug' => $slug],
                [
                    'title' => $title,
                    'summary' => $summary,
                    'status' => $status,
                    'search_weight' => $weight,
                    'is_ai_readable' => $status === KnowledgeBaseArticleStatus::Published,
                    'published_at' => $status === KnowledgeBaseArticleStatus::Draft ? null : now()->subDays($index + 3),
                ],
            );

            $version = KnowledgeBaseArticleVersion::query()->updateOrCreate(
                ['article_id' => $article->getKey(), 'version' => 'v1'],
                [
                    'title' => $title,
                    'summary' => $summary,
                    'body' => '<p>' . $summary . '</p>',
                    'author_type' => null,
                    'author_id' => null,
                    'published_at' => $status === KnowledgeBaseArticleStatus::Draft ? null : now()->subDays($index + 3),
                ],
            );

            $article->forceFill(['current_version_id' => $version->getKey()])->save();
        }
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
                && $basePath === $appPath
                && ($basePath === realpath((str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/vendor/orchestra/testbench-core/laravel')
                    || str_starts_with($basePath, (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/tmp/testbench-skeletons/')),
            RuntimeException::class,
            'Knowledge Base screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }

    private static function isLocalOrTestingEnvironment(): bool
    {
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        return in_array($environment, ['local', 'testing'], true);
    }

    private static function integerKey(mixed $key): int
    {
        if (is_int($key)) {
            return $key;
        }

        if (is_string($key) && ctype_digit($key)) {
            return (int) $key;
        }

        throw new RuntimeException('Knowledge Base screenshot fixtures require integer model keys.');
    }
}

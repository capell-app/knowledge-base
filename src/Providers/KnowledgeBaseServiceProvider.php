<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Providers;

use Capell\Core\Data\VendorAssetData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Packages\RouteGroupIsolation;
use Capell\Core\Support\TableName;
use Capell\DiscoveryFoundation\Contracts\PublicUrlContributor;
use Capell\Frontend\Contracts\FrontendOutputCacheInvalidator;
use Capell\Frontend\Support\Cache\CacheInvalidationRegistry;
use Capell\KnowledgeBase\Actions\ForgetKnowledgeBaseArticleFeedbackSummaryAction;
use Capell\KnowledgeBase\Bridges\KnowledgeBaseSearchBridge;
use Capell\KnowledgeBase\Bridges\KnowledgeBaseSitemapBridge;
use Capell\KnowledgeBase\Console\Commands\DemoCommand;
use Capell\KnowledgeBase\Console\Commands\PruneKnowledgeBaseHistoryCommand;
use Capell\KnowledgeBase\Console\Commands\SeedKnowledgeBaseScreenshotFixtureCommand;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Support\PublicUrls\KnowledgeBasePublicUrlContributor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Override;
use Spatie\LaravelPackageTools\Package;

final class KnowledgeBaseServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-knowledge-base';

    public static string $packageName = 'capell-app/knowledge-base';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile('capell-knowledge-base')
            ->hasTranslations()
            ->hasViews()
            ->hasRoute('web')
            ->hasCommands([
                DemoCommand::class,
                PruneKnowledgeBaseHistoryCommand::class,
                SeedKnowledgeBaseScreenshotFixtureCommand::class,
            ])
            ->hasMigrations([
                '2026_05_31_000001_create_knowledge_base_tables',
                '2026_07_10_000001_add_feedback_deduplication_key',
                '2026_10_04_000001_remove_implicit_timestamp_updates_from_knowledge_base',
                '2026_11_14_000001_add_knowledge_base_feedback_moderation',
                '2026_12_06_000001_shorten_prefixed_knowledge_base_index_names',
                '2026_12_24_000001_add_visibility_confirmed_at_to_knowledge_base_collections',
                '2026_12_30_000010_index_the_columns_knowledge_base_looks_up',
                '2026_12_30_000020_add_a_bin_to_the_knowledge_base',
                '2026_12_31_000001_create_knowledge_base_old_addresses_table',
            ]);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->register(ConsoleServiceProvider::class);

        $this->app->register(AdminServiceProvider::class);
    }

    #[Override]
    protected function bootPackageRoutes(): self
    {
        return $this;
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../../resources/lang', self::$name);

        RouteGroupIsolation::run($this->app->make(Router::class), function (): void {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        });

        $this
            ->registerTailwindSources()
            ->registerModels()
            ->registerMorphMap()
            ->registerCacheInvalidationDependencies()
            ->registerSearchableSource()
            ->registerPublicUrlContributors()
            ->registerProtectedTables()
            ->registerSchedule(static function (Schedule $schedule): void {
                $schedule->command('capell:knowledge-base:prune')->daily()->withoutOverlapping()->onOneServer();
            });
    }

    private function registerTailwindSources(): self
    {
        CapellCore::registerVendorAsset(
            VendorAssetData::tailwindSource('resources/views/**/*.blade.php', self::$packageName),
        );

        return $this;
    }

    private function registerModels(): self
    {
        $this->surface()->models([
            KnowledgeBaseCollection::class,
            KnowledgeBaseArticle::class,
            KnowledgeBaseArticleVersion::class,
            KnowledgeBaseArticleFeedback::class,
            KnowledgeBaseRelatedArticle::class,
        ]);

        KnowledgeBaseArticleFeedback::saved(static function (KnowledgeBaseArticleFeedback $feedback): void {
            ForgetKnowledgeBaseArticleFeedbackSummaryAction::run((int) $feedback->article_id);
        });
        KnowledgeBaseArticleFeedback::deleted(static function (KnowledgeBaseArticleFeedback $feedback): void {
            ForgetKnowledgeBaseArticleFeedbackSummaryAction::run((int) $feedback->article_id);
        });

        KnowledgeBaseSitemapBridge::register();

        return $this->registerStoredNotFoundInvalidation();
    }

    /**
     * A "page not found" that was stored at a help address records no article, so publishing or moving one there
     * would leave it in place. Every stored page is renewed when an article may have appeared at an address.
     */
    private function registerStoredNotFoundInvalidation(): self
    {
        $renew = static function (): void {
            if (app()->bound(FrontendOutputCacheInvalidator::class)) {
                DB::afterCommit(static fn () => resolve(FrontendOutputCacheInvalidator::class)->invalidateAll());
            }
        };

        KnowledgeBaseArticle::saved(static function (KnowledgeBaseArticle $article) use ($renew): void {
            if ($article->wasRecentlyCreated || $article->wasChanged(['slug', 'collection_id', 'status'])) {
                $renew();
            }
        });
        KnowledgeBaseArticle::restored($renew);
        KnowledgeBaseCollection::updated(static function (KnowledgeBaseCollection $collection) use ($renew): void {
            if ($collection->wasChanged(['slug', 'is_public'])) {
                $renew();
            }
        });
        KnowledgeBaseCollection::restored($renew);

        return $this;
    }

    private function registerMorphMap(): self
    {
        Relation::morphMap([
            'knowledge_base_collection' => KnowledgeBaseCollection::class,
            'knowledge_base_article' => KnowledgeBaseArticle::class,
            'knowledge_base_article_version' => KnowledgeBaseArticleVersion::class,
        ]);

        return $this;
    }

    private function registerProtectedTables(): self
    {
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_collections'));
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_articles'));
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_article_versions'));
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_article_feedback'));
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_related_articles'));
        CapellCore::registerProtectedTable(TableName::resolve('knowledge_base_old_addresses'));

        return $this;
    }

    private function registerCacheInvalidationDependencies(): self
    {
        $cacheInvalidationRegistryClass = CacheInvalidationRegistry::class;

        if (! class_exists($cacheInvalidationRegistryClass) || ! $this->app->bound($cacheInvalidationRegistryClass)) {
            return $this;
        }

        $registry = resolve($cacheInvalidationRegistryClass);

        if (! is_object($registry) || ! method_exists($registry, 'registerDependency')) {
            return $this;
        }

        $registry->registerDependency(KnowledgeBaseArticle::class, 'knowledge-base-*');
        $registry->registerDependency(KnowledgeBaseArticleVersion::class, 'knowledge-base-*');
        $registry->registerDependency(KnowledgeBaseCollection::class, 'knowledge-base-*');
        $registry->registerDependency(KnowledgeBaseArticleFeedback::class, 'knowledge-base-*');

        return $this;
    }

    private function registerSearchableSource(): self
    {
        if (! CapellCore::isPackageAvailable('capell-app/search')) {
            return $this;
        }

        $this->app->booted(function (): void {
            KnowledgeBaseSearchBridge::register($this->app, $this->configFloat('capell-knowledge-base.default_search_weight', 50.0));
        });

        return $this;
    }

    private function configFloat(string $key, float $fallback): float
    {
        $value = config($key, $fallback);

        return is_numeric($value) ? (float) $value : $fallback;
    }

    private function registerPublicUrlContributors(): self
    {
        if (! interface_exists(PublicUrlContributor::class)) {
            return $this;
        }

        $this->app->singleton(KnowledgeBasePublicUrlContributor::class);
        $this->app->tag([KnowledgeBasePublicUrlContributor::class], PublicUrlContributor::TAG);

        return $this;
    }
}

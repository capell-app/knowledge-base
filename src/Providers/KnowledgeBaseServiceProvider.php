<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Providers;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\DiscoveryFoundation\Contracts\PublicUrlContributor;
use Capell\Frontend\Support\Cache\CacheInvalidationRegistry;
use Capell\KnowledgeBase\Actions\ForgetKnowledgeBaseArticleFeedbackSummaryAction;
use Capell\KnowledgeBase\Console\Commands\DemoCommand;
use Capell\KnowledgeBase\Console\Commands\PruneKnowledgeBaseHistoryCommand;
use Capell\KnowledgeBase\Console\Commands\SeedKnowledgeBaseScreenshotFixtureCommand;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Support\PublicUrls\KnowledgeBasePublicUrlContributor;
use Capell\Search\Data\SearchableSourceData;
use Capell\Search\Support\SearchableSourceRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Override;
use Spatie\LaravelPackageTools\Package;

final class KnowledgeBaseServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-knowledge-base';

    public static string $packageName = 'capell-app/knowledge-base';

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
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->register(AdminServiceProvider::class);

        $this->app->booted(function (): void {
            if (! $this->isPackageInstalled()) {
                return;
            }

            $this
                ->registerModels()
                ->registerMorphMap()
                ->registerCacheInvalidationDependencies()
                ->registerSearchableSource()
                ->registerPublicUrlContributors()
                ->registerProtectedTables();
        });
    }

    #[Override]
    protected function isPackageInstalled(): bool
    {
        return CapellCore::isPackageInstalled(self::$packageName);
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
        CapellCore::registerProtectedTable('knowledge_base_collections');
        CapellCore::registerProtectedTable('knowledge_base_articles');
        CapellCore::registerProtectedTable('knowledge_base_article_versions');
        CapellCore::registerProtectedTable('knowledge_base_article_feedback');
        CapellCore::registerProtectedTable('knowledge_base_related_articles');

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
        if (! class_exists(SearchableSourceRegistry::class) || ! class_exists(SearchableSourceData::class)) {
            return $this;
        }

        $registerSource = function (SearchableSourceRegistry $registry): void {
            $registry->register(new SearchableSourceData(
                key: 'knowledge-base',
                label: __('capell-knowledge-base::generic.search.source_label'),
                modelClass: KnowledgeBaseArticle::class,
                type: 'knowledge-base',
                enabledSettingKey: 'sources.knowledge-base.enabled',
                enabledByDefault: true,
                weight: $this->configFloat('capell-knowledge-base.default_search_weight', 50.0),
            ));
        };

        $this->app->afterResolving(SearchableSourceRegistry::class, $registerSource);

        if ($this->app->bound(SearchableSourceRegistry::class)) {
            $registerSource($this->app->make(SearchableSourceRegistry::class));
        }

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

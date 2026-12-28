<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Providers;

use Capell\Admin\Contracts\Diagnostics\SiteHealthReportExtender;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\CapellAdminManager;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\KnowledgeBase\Enums\ResourceEnum;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticlePolicy;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticleVersionPolicy;
use Capell\KnowledgeBase\Policies\KnowledgeBaseCollectionPolicy;
use Capell\KnowledgeBase\Support\Admin\KnowledgeBaseSiteHealthReportExtender;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Override;

final class AdminServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->registerInstalledRuntime(KnowledgeBaseServiceProvider::$packageName, 'admin');
    }

    protected function bootInstalledRuntime(): void
    {
        if (! $this->app->bound(CapellAdminManager::class)) {
            return;
        }

        $this
            ->registerPolicies()
            ->registerResources();

        $this->app->tag([KnowledgeBaseSiteHealthReportExtender::class], SiteHealthReportExtender::TAG);
    }

    private function registerPolicies(): self
    {
        Gate::policy(KnowledgeBaseCollection::class, KnowledgeBaseCollectionPolicy::class);
        Gate::policy(KnowledgeBaseArticle::class, KnowledgeBaseArticlePolicy::class);
        Gate::policy(KnowledgeBaseArticleVersion::class, KnowledgeBaseArticleVersionPolicy::class);
        Gate::policy(KnowledgeBaseRelatedArticle::class, KnowledgeBaseArticlePolicy::class);

        return $this;
    }

    private function registerResources(): self
    {
        foreach (ResourceEnum::cases() as $resource) {
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::resource(
                class: $resource->value,
                group: $resource->name,
            ));
        }

        return $this;
    }
}

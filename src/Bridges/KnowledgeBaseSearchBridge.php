<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Bridges;

use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\Search\Data\SearchableSourceData;
use Capell\Search\Support\SearchableSourceRegistry;
use Illuminate\Contracts\Foundation\Application;

/** Registers the Knowledge Base search source. Callers confirm Search is available first. */
final class KnowledgeBaseSearchBridge
{
    public static function register(Application $app, float $weight): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/search')) {
            return;
        }

        $registerSource = static function (SearchableSourceRegistry $registry) use ($weight): void {
            $registry->register(new SearchableSourceData(
                key: 'knowledge-base',
                label: __('capell-knowledge-base::generic.search.source_label'),
                modelClass: KnowledgeBaseArticle::class,
                type: 'knowledge-base',
                enabledSettingKey: 'sources.knowledge-base.enabled',
                enabledByDefault: true,
                weight: $weight,
            ));
        };

        $app->afterResolving(SearchableSourceRegistry::class, $registerSource);

        if ($app->resolved(SearchableSourceRegistry::class)) {
            $registerSource($app->make(SearchableSourceRegistry::class));
        }
    }
}

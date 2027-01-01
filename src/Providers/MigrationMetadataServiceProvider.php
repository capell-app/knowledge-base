<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/knowledge-base', __DIR__ . '/../../database/migrations', [
                '2026_05_31_000001_create_knowledge_base_tables' => ['knowledge_base_collections', 'knowledge_base_articles', 'knowledge_base_article_versions', 'knowledge_base_article_feedback', 'knowledge_base_related_articles'],
                '2026_12_31_000001_create_knowledge_base_old_addresses_table' => ['knowledge_base_old_addresses'],
            ]);
        });
    }
}

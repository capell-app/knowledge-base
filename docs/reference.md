# Knowledge Base reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/knowledge-base`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Knowledge Base is an **Available** Capell package in the **Capell Engagement & CRM** product group. It ships as `capell-app/knowledge-base` and extends these surfaces: frontend, admin.

- Status: Available
- Tier: free
- Bundle: engagement-crm
- Composer package: `capell-app/knowledge-base`
- Namespace: `Capell\KnowledgeBase`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider`
- `Capell\KnowledgeBase\Providers\MigrationMetadataServiceProvider`
- `Capell\KnowledgeBase\Providers\ConsoleServiceProvider`
- `Capell\KnowledgeBase\Providers\AdminServiceProvider`

### Config files

- `packages/knowledge-base/config/capell-knowledge-base.php`

### Migrations

- `packages/knowledge-base/database/migrations/2026_05_31_000001_create_knowledge_base_tables.php`
- `packages/knowledge-base/database/migrations/2026_07_10_000001_add_feedback_deduplication_key.php`
- `packages/knowledge-base/database/migrations/2026_10_04_000001_remove_implicit_timestamp_updates_from_knowledge_base.php`
- `packages/knowledge-base/database/migrations/2026_11_14_000001_add_knowledge_base_feedback_moderation.php`
- `packages/knowledge-base/database/migrations/2026_12_06_000001_shorten_prefixed_knowledge_base_index_names.php`
- `packages/knowledge-base/database/migrations/2026_12_24_000001_add_visibility_confirmed_at_to_knowledge_base_collections.php`
- `packages/knowledge-base/database/migrations/2026_12_30_000010_index_the_columns_knowledge_base_looks_up.php`
- `packages/knowledge-base/database/migrations/2026_12_30_000020_add_a_bin_to_the_knowledge_base.php`
- `packages/knowledge-base/database/migrations/2026_12_31_000001_create_knowledge_base_old_addresses_table.php`

### Models

- `KnowledgeBaseArticle`
- `KnowledgeBaseArticleFeedback`
- `KnowledgeBaseArticleVersion`
- `KnowledgeBaseCollection`
- `KnowledgeBaseRelatedArticle`

### Filament classes

- `KnowledgeBaseCluster`
- `ArticleTextEditor`
- `KnowledgeBaseArticleResource`
- `KeepsTextFormatting`
- `ShowsRefusedField`
- `CreateKnowledgeBaseArticle`
- `EditKnowledgeBaseArticle`
- `ListKnowledgeBaseArticles`
- `ArticleFeedbackRelationManager`
- `ArticleVersionsRelationManager`
- `RelatedArticlesRelationManager`
- `KnowledgeBaseCollectionResource`
- `CreateKnowledgeBaseCollection`
- `EditKnowledgeBaseCollection`
- `ListKnowledgeBaseCollections`

### Route files

- `packages/knowledge-base/routes/web.php`

### Policies

- `AbstractKnowledgeBaseResourcePolicy`
- `KnowledgeBaseArticlePolicy`
- `KnowledgeBaseArticleVersionPolicy`
- `KnowledgeBaseCollectionPolicy`

### Actions

- `BuildAiReadableKnowledgeBaseOutputAction`
- `BuildKnowledgeBaseArticleAvailabilityAction`
- `BuildKnowledgeBaseArticleFeedbackSummaryAction`
- `BuildKnowledgeBaseArticleSchemaAction`
- `BuildKnowledgeBaseFrontendResourcesAction`
- `BuildKnowledgeBaseSearchDocumentsAction`
- `BuildPublicKnowledgeBaseArticleDataAction`
- `BuildPublicKnowledgeBaseNavigationAction`
- `ConfirmKnowledgeBaseCollectionVisibilityAction`
- `CreateKnowledgeBaseArticleAction`
- `CreateKnowledgeBaseArticleVersionAction`
- `CreateKnowledgeBaseCollectionAction`
- `DeleteKnowledgeBaseCollectionAction`
- `FindKnowledgeBaseCollectionCyclesAction`
- `FindPublicKnowledgeBaseArticleAction`
- `ForgetKnowledgeBaseArticleFeedbackSummaryAction`
- `ModerateKnowledgeBaseArticleFeedbackAction`
- `PruneKnowledgeBaseHistoryAction`
- `PublishKnowledgeBaseArticleVersionAction`
- `RecordKnowledgeBaseArticleFeedbackAction`
- `RelateKnowledgeBaseArticlesAction`
- `ResolveKnowledgeBaseCollectionDescendantIdsAction`
- `ResolveNextKnowledgeBaseArticleVersionLabelAction`
- `SanitizeKnowledgeBaseArticleHtmlAction`
- `SeedKnowledgeBaseDemoAction`
- `SeedKnowledgeBaseScreenshotFixtureAction`
- `UpdateKnowledgeBaseArticleAction`
- `UpdateKnowledgeBaseCollectionAction`

### Data objects

- `AiReadableKnowledgeBaseArticleData`
- `CreateKnowledgeBaseArticleData`
- `CreateKnowledgeBaseArticleVersionData`
- `CreateKnowledgeBaseCollectionData`
- `KnowledgeBaseArticleAvailabilityData`
- `KnowledgeBaseArticleFeedbackSummaryData`
- `KnowledgeBaseSearchDocumentData`
- `PublicKnowledgeBaseArticleData`
- `PublicKnowledgeBaseNavigationItemData`
- `RecordKnowledgeBaseArticleFeedbackData`
- `SeedKnowledgeBaseDemoData`
- `UpdateKnowledgeBaseArticleData`
- `UpdateKnowledgeBaseCollectionData`

### Command signatures

- `capell:knowledge-base-demo`
- `capell:knowledge-base:prune`

### Manifest action API

- `buildAiReadableKnowledgeBaseOutput: Capell\KnowledgeBase\Actions\BuildAiReadableKnowledgeBaseOutputAction`
- `buildKnowledgeBaseArticleSchema: Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleSchemaAction`
- `buildKnowledgeBaseSearchDocuments: Capell\KnowledgeBase\Actions\BuildKnowledgeBaseSearchDocumentsAction`
- `buildPublicKnowledgeBaseArticleData: Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction`
- `buildPublicKnowledgeBaseNavigation: Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseNavigationAction`
- `createKnowledgeBaseArticle: Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction`
- `createKnowledgeBaseArticleVersion: Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleVersionAction`
- `pruneKnowledgeBaseHistory: Capell\KnowledgeBase\Actions\PruneKnowledgeBaseHistoryAction`
- `publishKnowledgeBaseArticleVersion: Capell\KnowledgeBase\Actions\PublishKnowledgeBaseArticleVersionAction`
- `recordKnowledgeBaseArticleFeedback: Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction`
- `relateKnowledgeBaseArticles: Capell\KnowledgeBase\Actions\RelateKnowledgeBaseArticlesAction`
- `seedKnowledgeBaseDemo: Capell\KnowledgeBase\Actions\SeedKnowledgeBaseDemoAction`

### Scheduled commands

- `capell:knowledge-base:prune (daily; package registered)`

### Console command classes

- `DemoCommand`
- `PruneKnowledgeBaseHistoryCommand`
- `SeedKnowledgeBaseScreenshotFixtureCommand`

### Manifest contributions

- `admin-resource: Capell\KnowledgeBase\Manifest\KnowledgeBaseArticleResourceContribution`
- `admin-resource: Capell\KnowledgeBase\Manifest\KnowledgeBaseCollectionResourceContribution`
- `migration: Capell\KnowledgeBase\Manifest\KnowledgeBaseMigrationsContribution`
- `model: Capell\KnowledgeBase\Manifest\KnowledgeBaseModelsContribution`
- `route: Capell\KnowledgeBase\Manifest\KnowledgeBaseFrontendRoutesContribution`
- `scheduled-job: Capell\KnowledgeBase\Manifest\KnowledgeBaseRetentionScheduleContribution`

### Health checks

- `Capell\KnowledgeBase\Health\KnowledgeBaseHealthCheck`

### Blade views

- `packages/knowledge-base/resources/views/article.blade.php`
- `packages/knowledge-base/resources/views/index.blade.php`
- `packages/knowledge-base/resources/views/partials/collection-navigation.blade.php`

### Cache tags

- `knowledge-base`


## Data Model

- Required tables: `knowledge_base_collections`, `knowledge_base_articles`, `knowledge_base_article_versions`, `knowledge_base_article_feedback`, `knowledge_base_related_articles`, `knowledge_base_old_addresses`.
- Models: `KnowledgeBaseArticle`, `KnowledgeBaseArticleFeedback`, `KnowledgeBaseArticleVersion`, `KnowledgeBaseCollection`, `KnowledgeBaseRelatedArticle`.
- Migration files: `2026_05_31_000001_create_knowledge_base_tables.php`, `2026_07_10_000001_add_feedback_deduplication_key.php`, `2026_10_04_000001_remove_implicit_timestamp_updates_from_knowledge_base.php`, `2026_11_14_000001_add_knowledge_base_feedback_moderation.php`, `2026_12_06_000001_shorten_prefixed_knowledge_base_index_names.php`, `2026_12_24_000001_add_visibility_confirmed_at_to_knowledge_base_collections.php`, `2026_12_30_000010_index_the_columns_knowledge_base_looks_up.php`, `2026_12_30_000020_add_a_bin_to_the_knowledge_base.php`, `2026_12_31_000001_create_knowledge_base_old_addresses_table.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships and null-on-delete relationships; retention is scheduled through `capell:knowledge-base:prune` (daily; registered by the package provider).

<!-- prettier-ignore-end -->

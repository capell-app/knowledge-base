<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Core\Contracts\Extensions\RegistersExtensionRoute;
use Capell\KnowledgeBase\Actions\BuildAiReadableKnowledgeBaseOutputAction;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleSchemaAction;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseSearchDocumentsAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseDemoAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Enums\ResourceEnum;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\ListKnowledgeBaseArticles;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleFeedbackRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleVersionsRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\RelatedArticlesRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\CreateKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\EditKnowledgeBaseCollection;
use Capell\KnowledgeBase\Filament\Resources\Collections\Pages\ListKnowledgeBaseCollections;
use Capell\KnowledgeBase\Manifest\KnowledgeBaseArticleResourceContribution;
use Capell\KnowledgeBase\Manifest\KnowledgeBaseCollectionResourceContribution;
use Capell\KnowledgeBase\Manifest\KnowledgeBaseFrontendRoutesContribution;
use Capell\KnowledgeBase\Manifest\KnowledgeBaseModelsContribution;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Providers\AdminServiceProvider;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Livewire\LivewireServiceProvider;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

/**
 * @param  array<string, mixed>  $array
 * @return array<array-key, mixed>
 */
function knowledgeBaseManifestArray(array $array, string $key): array
{
    $value = $array[$key] ?? null;

    throw_unless(is_array($value), RuntimeException::class, sprintf('Expected manifest [%s] to be an array.', $key));

    return $value;
}

/**
 * @param  array<array-key, object>  $actions
 * @return list<string>
 */
it('exposes translated collection and article admin resources', function (): void {
    $collectionPages = KnowledgeBaseCollectionResource::getPages();
    $articlePages = KnowledgeBaseArticleResource::getPages();

    expect(KnowledgeBaseCollectionResource::getModel())->toBe(KnowledgeBaseCollection::class)
        ->and(KnowledgeBaseCollectionResource::shouldRegisterNavigation())->toBeTrue()
        ->and(KnowledgeBaseCollectionResource::getNavigationGroup())->toBe(NavigationGroupEnum::Website)
        ->and(KnowledgeBaseCollectionResource::getNavigationLabel())->toBe('Collections')
        ->and(KnowledgeBaseCollectionResource::getModelLabel())->toBe('knowledge base collection')
        ->and(array_keys($collectionPages))->toBe(['index', 'create', 'edit'])
        ->and($collectionPages['index']->getPage())->toBe(ListKnowledgeBaseCollections::class)
        ->and($collectionPages['create']->getPage())->toBe(CreateKnowledgeBaseCollection::class)
        ->and($collectionPages['edit']->getPage())->toBe(EditKnowledgeBaseCollection::class)
        ->and(KnowledgeBaseArticleResource::getModel())->toBe(KnowledgeBaseArticle::class)
        ->and(KnowledgeBaseArticleResource::shouldRegisterNavigation())->toBeTrue()
        ->and(KnowledgeBaseArticleResource::getNavigationGroup())->toBe(NavigationGroupEnum::Website)
        ->and(KnowledgeBaseArticleResource::getNavigationLabel())->toBe('Articles')
        ->and(KnowledgeBaseArticleResource::getModelLabel())->toBe('knowledge base article')
        ->and(array_keys($articlePages))->toBe(['index', 'create', 'edit'])
        ->and($articlePages['index']->getPage())->toBe(ListKnowledgeBaseArticles::class)
        ->and($articlePages['create']->getPage())->toBe(CreateKnowledgeBaseArticle::class)
        ->and($articlePages['edit']->getPage())->toBe(EditKnowledgeBaseArticle::class)
        ->and(KnowledgeBaseArticleResource::getRelations())->toBe([
            ArticleVersionsRelationManager::class,
            RelatedArticlesRelationManager::class,
            ArticleFeedbackRelationManager::class,
        ])
        ->and(ResourceEnum::Collections->value)->toBe(KnowledgeBaseCollectionResource::class)
        ->and(ResourceEnum::Articles->value)->toBe(KnowledgeBaseArticleResource::class);
});

it('declares admin providers, resources, and owned tables in the manifest', function (): void {
    $decodedManifest = json_decode(
        File::get(__DIR__ . '/../../../capell.json'),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );
    throw_unless(is_array($decodedManifest), RuntimeException::class, 'Expected knowledge base manifest to decode to an array.');

    $manifest = [];

    foreach ($decodedManifest as $key => $value) {
        throw_unless(is_string($key), RuntimeException::class, 'Expected knowledge base manifest to use string keys.');

        $manifest[$key] = $value;
    }

    $dependencies = knowledgeBaseManifestArray($manifest, 'dependencies');
    $providers = knowledgeBaseManifestArray($manifest, 'providers');
    $database = knowledgeBaseManifestArray($manifest, 'database');
    $actions = knowledgeBaseManifestArray($manifest, 'actions');
    $commands = knowledgeBaseManifestArray($manifest, 'commands');
    $security = knowledgeBaseManifestArray($manifest, 'security');
    $publicSurface = knowledgeBaseManifestArray($security, 'publicSurface');
    $sensitiveData = knowledgeBaseManifestArray($security, 'sensitiveData');
    $performance = knowledgeBaseManifestArray($manifest, 'performance');
    $cacheSafety = knowledgeBaseManifestArray($performance, 'cacheSafety');
    $invalidationSources = $cacheSafety['invalidationSources'] ?? [];
    $contributionTraceability = knowledgeBaseManifestArray($manifest, 'contributionTraceability');

    throw_unless(is_array($invalidationSources), RuntimeException::class, 'Expected manifest cache invalidation sources to be an array.');

    expect($dependencies['requires'] ?? [])->toContain('capell-app/admin', 'capell-app/core', 'capell-app/frontend')
        ->and($providers['admin'] ?? [])->toContain(AdminServiceProvider::class)
        ->and($database['requiredTables'] ?? [])->toBe([
            'knowledge_base_collections',
            'knowledge_base_articles',
            'knowledge_base_article_versions',
            'knowledge_base_article_feedback',
            'knowledge_base_related_articles',
        ])
        ->and($manifest['contributes'])->toContain([
            'type' => 'admin-resource',
            'key' => 'resource:KnowledgeBaseCollection:default',
            'class' => KnowledgeBaseCollectionResourceContribution::class,
            'resourceClass' => KnowledgeBaseCollectionResource::class,
            'group' => 'KnowledgeBaseCollection',
        ])
        ->and($manifest['contributes'])->toContain([
            'type' => 'admin-resource',
            'key' => 'resource:KnowledgeBaseArticle:default',
            'class' => KnowledgeBaseArticleResourceContribution::class,
            'resourceClass' => KnowledgeBaseArticleResource::class,
            'group' => 'KnowledgeBaseArticle',
        ])
        ->and($manifest['contributes'])->toContain([
            'type' => 'model',
            'class' => KnowledgeBaseModelsContribution::class,
        ])
        ->and($manifest['contributes'])->toContain([
            'type' => 'route',
            'class' => KnowledgeBaseFrontendRoutesContribution::class,
        ])
        ->and(class_implements(KnowledgeBaseFrontendRoutesContribution::class))->toContain(RegistersExtensionRoute::class)
        ->and($actions['buildKnowledgeBaseSearchDocuments'] ?? null)
        ->toBe(BuildKnowledgeBaseSearchDocumentsAction::class)
        ->and($actions['buildAiReadableKnowledgeBaseOutput'] ?? null)
        ->toBe(BuildAiReadableKnowledgeBaseOutputAction::class)
        ->and($actions['buildKnowledgeBaseArticleSchema'] ?? null)
        ->toBe(BuildKnowledgeBaseArticleSchemaAction::class)
        ->and($actions['seedKnowledgeBaseDemo'] ?? null)
        ->toBe(SeedKnowledgeBaseDemoAction::class)
        ->and($commands['demo'] ?? null)->toBe('capell:knowledge-base-demo')
        ->and($commands['demoParams'] ?? null)->toBe(['sites', 'languages', 'force'])
        ->and($publicSurface['routeNames'] ?? null)->toBe([
            'GET /docs (capell-knowledge-base.index)',
            'GET /docs/llms.txt (capell-knowledge-base.ai-output)',
            'GET /docs/{collectionSlug}/{articleSlug} (capell-knowledge-base.article)',
            'POST /docs/{collectionSlug}/{articleSlug}/feedback (capell-knowledge-base.article.feedback)',
        ])
        ->and($publicSurface['throttledRoutes'] ?? null)->toBe([
            'POST /docs/{collectionSlug}/{articleSlug}/feedback (capell-knowledge-base.article.feedback)',
        ])
        ->and($sensitiveData['hashedTokenFields'] ?? null)->toBe([
            'knowledge_base_article_feedback.user_agent_hash',
            'knowledge_base_article_feedback.visitor_hash',
        ])
        ->and($cacheSafety['variesBy'] ?? null)->toBe([])
        ->and(array_column($invalidationSources, 'model'))->toBe([
            KnowledgeBaseCollection::class,
            KnowledgeBaseArticle::class,
            KnowledgeBaseArticleVersion::class,
        ])
        ->and($manifest['capabilities'])->toBe(['knowledge-base', 'knowledge-base-admin', 'knowledge-base-frontend'])
        ->and($contributionTraceability['deferredContributions'] ?? [])->not->toContain(
            'ai-discovery-output',
            'migration',
            'model',
            'search-index',
        )
        ->and($contributionTraceability['deferredContributions'] ?? [])->toBe([]);
});

it('builds knowledge base resource forms and tables with configured controls', function (): void {
    expect(knowledgeBaseAdminFormComponentClasses(KnowledgeBaseCollectionResource::form(Schema::make())))->toBe([
        TextInput::class,
        TextInput::class,
        TextInput::class,
        Select::class,
        Textarea::class,
        TextInput::class,
        Select::class,
    ])
        ->and(knowledgeBaseAdminFormComponentClasses(KnowledgeBaseArticleResource::form(Schema::make())))->toBe([
            Select::class,
            Select::class,
            TextInput::class,
            TextInput::class,
            Textarea::class,
            Textarea::class,
            TextInput::class,
            TextInput::class,
            Toggle::class,
        ])
        ->and(array_keys(KnowledgeBaseCollectionResource::table(AdminSurfaceAssertions::table())->getColumns()))->toBe([
            'title',
            'slug',
            'is_public',
            'sort_order',
            'articles_count',
        ])
        ->and(array_map(
            static fn (object $column): string => $column::class,
            array_values(KnowledgeBaseCollectionResource::table(AdminSurfaceAssertions::table())->getColumns()),
        ))->toBe([
            TextColumn::class,
            TextColumn::class,
            IconColumn::class,
            TextColumn::class,
            TextColumn::class,
        ])
        ->and(array_keys(KnowledgeBaseArticleResource::table(AdminSurfaceAssertions::table())->getColumns()))->toBe([
            'title',
            'collection.title',
            'status',
            'public_availability',
            'is_ai_readable',
            'search_weight',
            'feedback_count',
            'helpful_feedback_rate',
            'published_at',
        ])
        ->and(array_keys(KnowledgeBaseArticleResource::table(AdminSurfaceAssertions::table())->getFilters()))->toBe([
            'status',
            'collection_id',
        ])
        ->and(KnowledgeBaseArticleResource::table(AdminSurfaceAssertions::table())->getFilters()['status'])->toBeInstanceOf(SelectFilter::class)
        ->and(KnowledgeBaseArticleStatus::Archived->getLabel())->toBe(__('capell-knowledge-base::generic.article_status.archived'));
});

it('exposes article version history in the article edit surface', function (): void {
    $relationManager = new ArticleVersionsRelationManager;
    $table = $relationManager->table(AdminSurfaceAssertions::table());

    expect(ArticleVersionsRelationManager::getTitle(KnowledgeBaseArticle::factory()->make(), EditKnowledgeBaseArticle::class))
        ->toBe(__('capell-knowledge-base::generic.admin.relations.versions'))
        ->and(array_keys($table->getColumns()))->toBe([
            'version',
            'title',
            'current_version',
            'published_at',
            'created_at',
        ])
        ->and(array_map(
            static fn (object $column): string => $column::class,
            array_values($table->getColumns()),
        ))->toBe([
            TextColumn::class,
            TextColumn::class,
            IconColumn::class,
            TextColumn::class,
            TextColumn::class,
        ]);
});

it('exposes related article editing in the article edit surface', function (): void {
    $relationManager = new RelatedArticlesRelationManager;
    $table = $relationManager->table(AdminSurfaceAssertions::table());

    expect(RelatedArticlesRelationManager::getTitle(KnowledgeBaseArticle::factory()->make(), EditKnowledgeBaseArticle::class))
        ->toBe(__('capell-knowledge-base::generic.admin.relations.related_articles'))
        ->and(array_keys($table->getColumns()))->toBe([
            'relatedArticle.title',
            'relatedArticle.collection.title',
            'relation_type',
            'sort_order',
            'updated_at',
        ])
        ->and(array_map(
            static fn (object $column): string => $column::class,
            array_values($table->getColumns()),
        ))->toBe([
            TextColumn::class,
            TextColumn::class,
            TextColumn::class,
            TextColumn::class,
            TextColumn::class,
        ])
        ->and(AdminSurfaceAssertions::actionNames($table->getHeaderActions()))->toBe(['relate_article'])
        ->and(AdminSurfaceAssertions::actionNames($table->getRecordActions()))->toBe(['update_relation']);
});

it('saves article edits as published versions through the edit page adapter', function (): void {
    $collection = KnowledgeBaseCollection::factory()->create([
        'title' => 'Support Docs',
        'slug' => 'support-docs',
        'key' => 'support-docs',
    ]);

    $article = CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Install Capell',
        body: '<p>Install v1.</p>',
        summary: 'Initial install guide.',
        status: KnowledgeBaseArticleStatus::Published,
    ));

    $updated = knowledgeBaseSaveArticle(new EditKnowledgeBaseArticle, $article, [
        'collection_id' => $collection->getKey(),
        'status' => KnowledgeBaseArticleStatus::Published->value,
        'title' => 'Install Capell Updated',
        'slug' => 'install-capell-updated',
        'summary' => 'Updated install guide.',
        'body' => '<p>Install v2.</p>',
        'version' => 'v2',
        'search_weight' => 120,
        'is_ai_readable' => '0',
    ]);

    $article->refresh()->load('currentVersion');

    expect($updated)->toBeInstanceOf(KnowledgeBaseArticle::class)
        ->and($article->title)->toBe('Install Capell Updated')
        ->and($article->slug)->toBe('install-capell-updated')
        ->and($article->status)->toBe(KnowledgeBaseArticleStatus::Published)
        ->and($article->search_weight)->toBe(120)
        ->and($article->is_ai_readable)->toBeFalse()
        ->and($article->versions()->count())->toBe(2)
        ->and($article->currentVersion?->version)->toBe('v2')
        ->and($article->currentVersion?->body)->toBe('<p>Install v2.</p>')
        ->and($article->currentVersion?->published_at)->not->toBeNull();
});

it('builds knowledge base list page create actions with translated labels', function (): void {
    $collectionActions = knowledgeBaseAdminListPageHeaderActions(new ListKnowledgeBaseCollections);
    $articleActions = knowledgeBaseAdminListPageHeaderActions(new ListKnowledgeBaseArticles);

    expect($collectionActions)->toHaveCount(1)
        ->and($collectionActions[0])->toBeInstanceOf(CreateAction::class)
        ->and($collectionActions[0]->getName())->toBe('create')
        ->and($collectionActions[0]->getLabel())->toBe(__('capell-knowledge-base::generic.admin.actions.create_collection'))
        ->and($articleActions)->toHaveCount(1)
        ->and($articleActions[0])->toBeInstanceOf(CreateAction::class)
        ->and($articleActions[0]->getName())->toBe('create')
        ->and($articleActions[0]->getLabel())->toBe(__('capell-knowledge-base::generic.admin.actions.create_article'));
});

/**
 * @return list<class-string>
 */
function knowledgeBaseAdminFormComponentClasses(Schema $schema): array
{
    $components = $schema->getComponents();

    expect($components)->toHaveCount(1)
        ->and($components[0])->toBeInstanceOf(Section::class);

    return array_map(
        static fn (object $component): string => $component::class,
        knowledgeBaseAdminChildComponents($components[0]),
    );
}

/**
 * @return list<object>
 */
function knowledgeBaseAdminChildComponents(object $component): array
{
    if (method_exists($component, 'getDefaultChildComponents')) {
        $components = $component->getDefaultChildComponents();

        return is_array($components) ? array_values($components) : [];
    }

    $reflectionProperty = new ReflectionProperty($component, 'childComponents');
    $childComponents = $reflectionProperty->getValue($component);

    return array_values($childComponents['default'] ?? []);
}

/**
 * @param  array<string, mixed>  $data
 */
function knowledgeBaseSaveArticle(EditKnowledgeBaseArticle $page, KnowledgeBaseArticle $article, array $data): Model
{
    app()->register(LivewireServiceProvider::class);
    Filament::setCurrentPanel(Panel::make()->id('knowledge-base-test')->authGuard('web'));
    Gate::before(static fn (mixed $user, string $ability): bool => true);
    $page->record = $article;
    $page->getSchema('form')?->fill($data);
    $page->save(shouldRedirect: false, shouldSendSavedNotification: false);

    return $article->refresh();
}

/**
 * @return array<int, CreateAction>
 */
function knowledgeBaseAdminListPageHeaderActions(ListRecords $page): array
{
    $page->cacheInteractsWithHeaderActions();

    $actions = $page->getCachedHeaderActions();
    foreach ($actions as $action) {
        throw_unless($action instanceof CreateAction, RuntimeException::class);
    }

    return array_values($actions);
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleAvailabilityAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Filament\Clusters\KnowledgeBaseCluster;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\ListKnowledgeBaseArticles;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleFeedbackRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\ArticleVersionsRelationManager;
use Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers\RelatedArticlesRelationManager;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Override;

final class KnowledgeBaseArticleResource extends Resource
{
    protected static ?string $cluster = KnowledgeBaseCluster::class;

    protected static ?string $slug = 'articles/knowledge-base-articles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Knowledge Base is one portfolio-wide documentation corpus. Do not expose
     * its records through a site-scoped admin session just because the backing
     * tables do not carry a site_id.
     *
     * @return Builder<KnowledgeBaseArticle>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        $query = KnowledgeBaseArticle::query();
        $actor = auth()->user();

        if (! $actor instanceof Authenticatable || ! SiteScope::isGlobalActor($actor)) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('title')
                        ->label(__('capell-knowledge-base::generic.admin.fields.title'))
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    ArticleTextEditor::formattingNotice(),
                    ArticleTextEditor::make(),
                    Textarea::make('summary')
                        ->label(__('capell-knowledge-base::generic.admin.fields.summary'))
                        ->helperText(__('capell-knowledge-base::generic.admin.help.summary'))
                        ->rows(3)
                        ->columnSpanFull(),
                    Select::make('collection_id')
                        ->label(__('capell-knowledge-base::generic.admin.fields.collection'))
                        ->options(static fn (): array => KnowledgeBaseCollection::query()
                            ->orderBy('title')
                            ->get()->mapWithKeys(static fn (KnowledgeBaseCollection $collection): array => [
                                $collection->id => $collection->title . ' — ' . __('capell-knowledge-base::generic.admin.availability.collection_' . ($collection->is_public ? 'public' : 'private')),
                            ])->all())
                        ->searchable()
                        ->required(),
                    Select::make('status')
                        ->label(__('capell-knowledge-base::generic.admin.fields.status'))
                        ->helperText(__('capell-knowledge-base::generic.admin.availability.requirements'))
                        ->options(self::statusOptions())
                        ->default(KnowledgeBaseArticleStatus::Draft->value)
                        ->selectablePlaceholder(false)
                        ->required(),
                ])
                ->columns(['default' => 1, 'lg' => 2])
                ->columnSpanFull(),
            Section::make(__('capell-knowledge-base::generic.admin.sections.more'))
                ->schema([
                    TextInput::make('slug')
                        ->label(__('capell-knowledge-base::generic.admin.fields.slug'))
                        ->helperText(__('capell-knowledge-base::generic.admin.help.slug'))
                        ->maxLength(255),
                    TextInput::make('version')
                        ->label(__('capell-knowledge-base::generic.admin.fields.version'))
                        ->helperText(__('capell-knowledge-base::generic.admin.help.version'))
                        ->default('v1')
                        ->maxLength(32),
                    Toggle::make('is_ai_readable')
                        ->label(__('capell-knowledge-base::generic.admin.editor.ai_readable'))
                        ->helperText(__('capell-knowledge-base::generic.admin.help.ai_readable'))
                        ->default(true)
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'lg' => 2])
                ->columnSpanFull()
                ->collapsed(),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withoutGlobalScope(SoftDeletingScope::class)->with(['collection', 'currentVersion'])->withCount([
                'feedback' => fn (Builder $feedbackQuery): Builder => $feedbackQuery->where('moderation_status', '!=', KnowledgeBaseFeedbackModerationStatus::Rejected),
                'feedback as helpful_feedback_count' => fn (Builder $feedbackQuery): Builder => $feedbackQuery
                    ->where('moderation_status', '!=', KnowledgeBaseFeedbackModerationStatus::Rejected)
                    ->where('helpful', true),
            ]))
            ->columns([
                TextColumn::make('title')
                    ->label(__('capell-knowledge-base::generic.admin.fields.title'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('collection.title')
                    ->label(__('capell-knowledge-base::generic.admin.fields.collection'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('capell-knowledge-base::generic.admin.fields.status'))
                    ->formatStateUsing(fn (KnowledgeBaseArticleStatus|string|null $state): string => self::formatStatus($state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('public_availability')
                    ->label(__('capell-knowledge-base::generic.admin.availability.heading'))
                    ->state(static fn (KnowledgeBaseArticle $record): string => BuildKnowledgeBaseArticleAvailabilityAction::run($record)->label()),
                IconColumn::make('is_ai_readable')
                    ->label(__('capell-knowledge-base::generic.admin.fields.ai_readable'))
                    ->boolean()
                    ->sortable(),
                TextColumn::make('feedback_count')
                    ->label(__('capell-knowledge-base::generic.admin.fields.feedback_count'))
                    ->sortable(),
                TextColumn::make('helpful_feedback_rate')
                    ->label(__('capell-knowledge-base::generic.admin.fields.helpful_feedback_rate'))
                    ->state(fn (KnowledgeBaseArticle $record): string => self::helpfulFeedbackRate($record)),
                TextColumn::make('published_at')
                    ->label(__('capell-knowledge-base::generic.admin.fields.published_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('capell-knowledge-base::generic.admin.fields.status'))
                    ->options(self::statusOptions()),
                SelectFilter::make('collection_id')
                    ->label(__('capell-knowledge-base::generic.admin.fields.collection'))
                    ->options(static fn (): array => KnowledgeBaseCollection::query()
                        ->orderBy('title')
                        ->pluck('title', 'id')
                        ->all()),
                TrashedFilter::make(),
            ])
            // What is in the bin is brought back before it is changed.
            ->recordUrl(static fn (KnowledgeBaseArticle $record): ?string => $record->trashed() ? null : self::getUrl('edit', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    self::deleteAction(),
                    RestoreAction::make(),
                    ForceDeleteAction::make()
                        ->modalHeading(__('capell-knowledge-base::generic.admin.actions.delete_article_for_good'))
                        ->modalDescription(__('capell-knowledge-base::generic.admin.actions.delete_article_for_good_description')),
                ])
                    ->color('gray'),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalHeading(__('capell-knowledge-base::generic.admin.actions.delete_article'))
            ->modalDescription(__('capell-knowledge-base::generic.admin.actions.delete_article_description'));
    }

    #[Override]
    public static function getModel(): string
    {
        return KnowledgeBaseArticle::class;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-knowledge-base::generic.admin.resources.articles');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(KnowledgeBaseServiceProvider::$packageName);
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return __('capell-knowledge-base::generic.admin.models.article');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return __('capell-knowledge-base::generic.admin.models.articles');
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListKnowledgeBaseArticles::route('/'),
            'create' => CreateKnowledgeBaseArticle::route('/create'),
            'edit' => EditKnowledgeBaseArticle::route('/{record}/edit'),
        ];
    }

    #[Override]
    public static function getRelations(): array
    {
        return [
            ArticleVersionsRelationManager::class,
            RelatedArticlesRelationManager::class,
            ArticleFeedbackRelationManager::class,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (KnowledgeBaseArticleStatus::cases() as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }

    private static function formatStatus(KnowledgeBaseArticleStatus|string|null $state): string
    {
        if ($state instanceof KnowledgeBaseArticleStatus) {
            return $state->getLabel();
        }

        if (is_string($state) && ($status = KnowledgeBaseArticleStatus::tryFrom($state)) instanceof KnowledgeBaseArticleStatus) {
            return $status->getLabel();
        }

        return '';
    }

    private static function helpfulFeedbackRate(KnowledgeBaseArticle $record): string
    {
        $feedbackCount = self::integerAttribute($record->getAttribute('feedback_count'));

        if ($feedbackCount === 0) {
            return __('capell-knowledge-base::generic.admin.feedback.no_votes');
        }

        $helpfulFeedbackCount = self::integerAttribute($record->getAttribute('helpful_feedback_count'));
        $percentage = (int) round(($helpfulFeedbackCount / $feedbackCount) * 100);

        return __('capell-knowledge-base::generic.admin.feedback.helpful_rate', [
            'percentage' => $percentage,
            'count' => $feedbackCount,
        ]);
    }

    private static function integerAttribute(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers;

use BackedEnum;
use Capell\KnowledgeBase\Actions\RelateKnowledgeBaseArticlesAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseRelatedArticleType;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;
use RuntimeException;

final class RelatedArticlesRelationManager extends RelationManager
{
    protected static string|BackedEnum|null $icon = 'heroicon-o-link';

    protected static ?string $recordTitleAttribute = 'relatedArticle.title';

    protected static string $relationship = 'relatedArticleLinks';

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('capell-knowledge-base::generic.admin.relations.related_articles');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('relatedArticle')->with(['relatedArticle.collection']))
            ->defaultSort('sort_order')
            ->headerActions([
                Action::make('relate_article')
                    ->label(__('capell-knowledge-base::generic.admin.actions.relate_article'))
                    ->icon('heroicon-o-plus')
                    ->authorize(fn (): bool => $this->canEditOwnerArticle())
                    ->schema($this->relationFormSchema())
                    ->action(fn (array $data): KnowledgeBaseRelatedArticle => $this->relateArticle($data)),
            ])
            ->recordActions([
                Action::make('update_relation')
                    ->label(__('capell-knowledge-base::generic.admin.actions.update_relation'))
                    ->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (KnowledgeBaseRelatedArticle $record): array => [
                        'related_article_id' => $record->related_article_id,
                        'relation_type' => $record->relation_type->value,
                        'sort_order' => $record->sort_order,
                    ])
                    ->authorize(fn (KnowledgeBaseRelatedArticle $record): bool => $this->canEditOwnerArticle($record))
                    ->schema($this->relationFormSchema())
                    ->action(fn (KnowledgeBaseRelatedArticle $record, array $data): KnowledgeBaseRelatedArticle => $this->relateArticle($data, $record)),
                Action::make('remove_relation')
                    ->label(__('capell-knowledge-base::generic.admin.actions.remove_relation'))
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('capell-knowledge-base::generic.admin.actions.remove_relation_description'))
                    ->authorize(fn (KnowledgeBaseRelatedArticle $record): bool => $this->canEditOwnerArticle($record))
                    ->action(static function (KnowledgeBaseRelatedArticle $record): void {
                        $record->delete();
                    }),
            ])
            ->columns([
                TextColumn::make('relatedArticle.title')
                    ->label(__('capell-knowledge-base::generic.admin.fields.related_article'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('relatedArticle.collection.title')
                    ->label(__('capell-knowledge-base::generic.admin.fields.collection'))
                    ->toggleable(),
                TextColumn::make('relation_type')
                    ->label(__('capell-knowledge-base::generic.admin.fields.relation_type'))
                    ->formatStateUsing(fn (KnowledgeBaseRelatedArticleType|string|null $state): string => $this->formatRelationType($state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->label(__('capell-knowledge-base::generic.admin.fields.sort_order'))
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label(__('capell-knowledge-base::generic.admin.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ]);
    }

    #[Override]
    protected function canCreate(): bool
    {
        return false;
    }

    /**
     * @return array<int, Select|TextInput>
     */
    private function relationFormSchema(): array
    {
        return [
            Select::make('related_article_id')
                ->label(__('capell-knowledge-base::generic.admin.fields.related_article'))
                ->options(fn (): array => $this->articleOptions())
                ->searchable()
                ->required(),
            Select::make('relation_type')
                ->label(__('capell-knowledge-base::generic.admin.fields.relation_type'))
                ->options($this->relationTypeOptions())
                ->default(KnowledgeBaseRelatedArticleType::Related->value)
                ->required(),
            TextInput::make('sort_order')
                ->label(__('capell-knowledge-base::generic.admin.fields.sort_order'))
                ->integer()
                ->minValue(0)
                ->default(0),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function articleOptions(): array
    {
        $ownerRecord = $this->ownerArticle();
        $options = [];

        $articles = KnowledgeBaseArticle::query()
            ->whereKeyNot($ownerRecord->getKey())
            ->orderBy('title')
            ->get(['id', 'title']);

        foreach ($articles as $article) {
            $articleId = $this->optionalInteger($article->getKey());

            if ($articleId !== null) {
                $options[$articleId] = $article->title;
            }
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function relationTypeOptions(): array
    {
        $options = [];

        foreach (KnowledgeBaseRelatedArticleType::cases() as $relationType) {
            $options[$relationType->value] = $relationType->getLabel();
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function relateArticle(array $data, ?KnowledgeBaseRelatedArticle $existingRelation = null): KnowledgeBaseRelatedArticle
    {
        // Re-check at the moment of the write: the action form can be submitted directly.
        abort_unless($this->canEditOwnerArticle($existingRelation), 403);

        $ownerRecord = $this->ownerArticle();
        $relatedArticle = KnowledgeBaseArticle::query()->findOrFail($this->requiredInteger($data['related_article_id'] ?? null, 'related_article_id'));
        abort_unless(Gate::allows('view', $relatedArticle), 403);
        $relationType = KnowledgeBaseRelatedArticleType::from($this->requiredString($data['relation_type'] ?? null, 'relation_type'));
        $sortOrder = max(0, $this->optionalInteger($data['sort_order'] ?? null) ?? 0);

        if ($existingRelation instanceof KnowledgeBaseRelatedArticle && $existingRelation->related_article_id !== $this->requiredInteger($relatedArticle->getKey(), 'related_article_id')) {
            $existingRelation->delete();
        }

        return RelateKnowledgeBaseArticlesAction::run($ownerRecord, $relatedArticle, $relationType, $sortOrder);
    }

    private function canEditOwnerArticle(?KnowledgeBaseRelatedArticle $relation = null): bool
    {
        $ownerRecord = $this->ownerArticle();

        $ownerKey = $ownerRecord->getKey();

        if ($relation instanceof KnowledgeBaseRelatedArticle && (! (is_int($ownerKey) || is_string($ownerKey)) || (string) $relation->article_id !== (string) $ownerKey)) {
            return false;
        }

        return Gate::allows('update', $ownerRecord);
    }

    private function ownerArticle(): KnowledgeBaseArticle
    {
        $ownerRecord = $this->getOwnerRecord();

        /** @var KnowledgeBaseArticle $ownerRecord */
        return $ownerRecord;
    }

    private function requiredInteger(mixed $value, string $field): int
    {
        $integer = $this->optionalInteger($value);

        throw_if($integer === null, RuntimeException::class, sprintf('Expected [%s] to be an integer.', $field));

        return $integer;
    }

    private function optionalInteger(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function requiredString(mixed $value, string $field): string
    {
        throw_unless(is_string($value) && $value !== '', RuntimeException::class, sprintf('Expected [%s] to be a string.', $field));

        return $value;
    }

    private function formatRelationType(KnowledgeBaseRelatedArticleType|string|null $state): string
    {
        if ($state instanceof KnowledgeBaseRelatedArticleType) {
            return $state->getLabel();
        }

        if (is_string($state) && ($relationType = KnowledgeBaseRelatedArticleType::tryFrom($state)) instanceof KnowledgeBaseRelatedArticleType) {
            return $relationType->getLabel();
        }

        return '';
    }
}

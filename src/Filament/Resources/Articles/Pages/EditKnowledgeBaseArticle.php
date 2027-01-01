<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\Pages;

use Capell\Admin\Filament\Concerns\HasPrimaryHeaderAction;
use Capell\Admin\Filament\Concerns\HoldsSavesDuringUploads;
use Capell\Admin\Filament\Concerns\KeepsTypedWork;
use Capell\Admin\Filament\Concerns\SavesAllOrNothing;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleAvailabilityAction;
use Capell\KnowledgeBase\Actions\ResolveNextKnowledgeBaseArticleVersionLabelAction;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns\KeepsTextFormatting;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns\ShowsRefusedField;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Override;

final class EditKnowledgeBaseArticle extends EditRecord
{
    use HasPrimaryHeaderAction;
    use HoldsSavesDuringUploads;
    use KeepsTextFormatting;
    use KeepsTypedWork;
    use SavesAllOrNothing {
        takeInNewerSave as private takeInNewerSaveOfOthers;
    }
    use ShowsRefusedField;

    protected static string $resource = KnowledgeBaseArticleResource::class;

    /**
     * Saving is at the top right, which a phone keeps at the bottom, as on the edit screen of pages and blog articles.
     *
     * @return array<string>
     */
    #[Override]
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'capell-page-editor'];
    }

    #[Override]
    public function getSubheading(): string|Htmlable|null
    {
        $article = $this->getRecord();
        if (! $article instanceof KnowledgeBaseArticle) {
            return null;
        }

        $availability = BuildKnowledgeBaseArticleAvailabilityAction::run($article);

        return $availability->publicPath === null
            ? $availability->label()
            : new HtmlString(__('capell-knowledge-base::generic.admin.availability.public_at', [
                'path' => '<a href="' . e($availability->publicPath) . '" target="_blank" rel="noopener" style="text-decoration: underline; text-underline-offset: 4px; overflow-wrap: anywhere">' . e($availability->publicPath) . '</a>',
            ]));
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            ...$this->holdSavesDuringUploads([
                $this->getSaveFormAction()->submit(null)->action(function (): void {
                    $this->save();
                }),
            ]),
            Action::make('open_public_article')
                ->label(__('capell-knowledge-base::generic.admin.actions.open_public_article'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->visible(fn (KnowledgeBaseArticle $record): bool => KnowledgeBaseArticleResource::canEdit($record)
                    && BuildKnowledgeBaseArticleAvailabilityAction::run($record)->publicPath !== null)
                ->url(fn (KnowledgeBaseArticle $record): ?string => BuildKnowledgeBaseArticleAvailabilityAction::run($record)->publicPath)
                ->openUrlInNewTab(),
            Action::make('edit_collection')
                ->label(__('capell-knowledge-base::generic.admin.actions.edit_collection'))
                ->icon('heroicon-o-pencil-square')
                ->visible(fn (KnowledgeBaseArticle $record): bool => $record->collection instanceof KnowledgeBaseCollection
                    && ! $record->collection->is_public
                    && KnowledgeBaseCollectionResource::canEdit($record->collection))
                ->url(fn (KnowledgeBaseArticle $record): ?string => $record->collection instanceof KnowledgeBaseCollection
                    && KnowledgeBaseCollectionResource::canEdit($record->collection)
                        ? KnowledgeBaseCollectionResource::getUrl('edit', ['record' => $record->collection]) : null),
            KnowledgeBaseArticleResource::deleteAction(),
        ];
    }

    /** @return array<Action> */
    #[Override]
    protected function getFormActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->record instanceof KnowledgeBaseArticle) {
            $currentVersion = $this->record->currentVersion()->first();

            $data['body'] = $currentVersion->body ?? '';
            $data['version'] = ResolveNextKnowledgeBaseArticleVersionLabelAction::run($this->record);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof KnowledgeBaseArticle) {
            return $record;
        }

        $collectionId = $data['collection_id'] ?? null;

        if (! is_int($collectionId) && ! is_string($collectionId)) {
            $collectionId = 0;
        }

        /** @var KnowledgeBaseCollection $collection */
        $collection = KnowledgeBaseCollection::query()->findOrFail($collectionId);

        return $this->showingRefusedField(fn (): Model => UpdateKnowledgeBaseArticleAction::run($record, new UpdateKnowledgeBaseArticleData(
            collection: $collection,
            title: $this->stringFromForm($data['title'] ?? null) ?? '',
            body: $this->stringFromForm($data['body'] ?? null) ?? '',
            slug: $this->stringFromForm($data['slug'] ?? null),
            summary: $this->stringFromForm($data['summary'] ?? null),
            version: $this->stringFromForm($data['version'] ?? null),
            status: KnowledgeBaseArticleStatus::tryFrom($this->stringFromForm($data['status'] ?? null) ?? '') ?? KnowledgeBaseArticleStatus::Draft,
            isAiReadable: $this->booleanFromForm($data['is_ai_readable'] ?? true),
            author: auth()->user() instanceof Model ? auth()->user() : null,
        )));
    }

    /** Somebody else's save fills the form again. Whether this person may type stays as it was until their own save. */
    protected function takeInNewerSave(): void
    {
        $holdsText = $this->holdsText;

        try {
            $this->takeInNewerSaveOfOthers();
        } finally {
            $this->holdsText = $holdsText;
        }
    }

    protected function afterFill(): void
    {
        $this->holdStoredText();
    }

    /** Each save takes a version label. The form stays open, so it needs the next one before it can save again. */
    protected function afterSave(): void
    {
        $this->refreshFormData(['slug', 'version']);
        $this->holdStoredText();
    }

    #[Override]
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label(__('capell-knowledge-base::generic.admin.actions.save_article'));
    }

    private function holdStoredText(): void
    {
        if ($this->record instanceof KnowledgeBaseArticle) {
            $this->holdTextWithFormatting((string) $this->record->fresh()?->currentVersion?->body);
        }
    }

    private function booleanFromForm(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    private function stringFromForm(mixed $value): ?string
    {
        if (is_string($value) || is_numeric($value)) {
            return (string) $value;
        }

        return null;
    }
}

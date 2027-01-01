<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Collections\Pages;

use Capell\Admin\Filament\Concerns\KeepsTypedWork;
use Capell\Admin\Filament\Concerns\SavesAllOrNothing;
use Capell\KnowledgeBase\Actions\UpdateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Data\UpdateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseCollectionVisibility;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Override;

final class EditKnowledgeBaseCollection extends EditRecord
{
    use KeepsTypedWork;
    use SavesAllOrNothing;

    protected static string $resource = KnowledgeBaseCollectionResource::class;

    /**
     * The list of visibilities knows no plain yes or no, and would open empty.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['is_public'] = KnowledgeBaseCollectionVisibility::fromIsPublic((bool) ($data['is_public'] ?? false))->value;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof KnowledgeBaseCollection) {
            return $record;
        }

        $parentId = $data['parent_id'] ?? null;
        $parent = is_numeric($parentId)
            ? KnowledgeBaseCollection::query()->find((int) $parentId)
            : null;

        try {
            return $this->updateCollection($record, $data, $parent);
        } catch (ValidationException $validationException) {
            throw ValidationException::withMessages(collect($validationException->errors())
                ->mapWithKeys(static fn (array $messages, string $field): array => ['data.' . $field => $messages])
                ->all());
        }
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [KnowledgeBaseCollectionResource::deleteAction()];
    }

    #[Override]
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label(__('capell-knowledge-base::generic.admin.actions.save_collection'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateCollection(KnowledgeBaseCollection $record, array $data, ?KnowledgeBaseCollection $parent): KnowledgeBaseCollection
    {
        return UpdateKnowledgeBaseCollectionAction::run($record, new UpdateKnowledgeBaseCollectionData(
            title: $this->stringFromForm($data['title'] ?? null, ''),
            slug: $this->nullableStringFromForm($data['slug'] ?? null),
            key: $this->nullableStringFromForm($data['key'] ?? null),
            description: $this->nullableStringFromForm($data['description'] ?? null),
            parent: $parent,
            sortOrder: $this->integerFromForm($data['sort_order'] ?? null),
            isPublic: $this->booleanFromForm($data['is_public'] ?? true),
        ));
    }

    private function booleanFromForm(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    private function integerFromForm(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function nullableStringFromForm(mixed $value): ?string
    {
        return is_scalar($value) ? trim((string) $value) : null;
    }

    private function stringFromForm(mixed $value, string $default): string
    {
        return $this->nullableStringFromForm($value) ?? $default;
    }
}

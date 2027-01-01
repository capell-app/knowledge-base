<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\Pages;

use Capell\Admin\Filament\Concerns\HasPrimaryHeaderAction;
use Capell\Admin\Filament\Concerns\HoldsSavesDuringUploads;
use Capell\Admin\Filament\Concerns\KeepsTypedWork;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns\KeepsTextFormatting;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns\ShowsRefusedField;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class CreateKnowledgeBaseArticle extends CreateRecord
{
    use HasPrimaryHeaderAction;
    use HoldsSavesDuringUploads;
    use KeepsTextFormatting;
    use KeepsTypedWork;
    use ShowsRefusedField;

    protected static string $resource = KnowledgeBaseArticleResource::class;

    /**
     * The same top as on the edit screen.
     *
     * @return array<string>
     */
    #[Override]
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'capell-page-editor'];
    }

    /** @return array<Action|ActionGroup> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return $this->holdSavesDuringUploads([
            $this->getCreateFormAction()->submit(null)->action(function (): void {
                $this->create();
            }),
            $this->getCreateAnotherFormAction(),
            $this->getCancelFormAction(),
        ]);
    }

    /** @return array<Action> */
    #[Override]
    protected function getFormActions(): array
    {
        return [];
    }

    /** "Create another" starts with an empty text, which holds nothing. */
    protected function afterFill(): void
    {
        $this->holdsText = false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        /** @var KnowledgeBaseCollection $collection */
        $collection = KnowledgeBaseCollection::query()->findOrFail((int) ($data['collection_id'] ?? 0));

        return $this->showingRefusedField(fn (): Model => CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
            collection: $collection,
            title: (string) ($data['title'] ?? ''),
            body: (string) ($data['body'] ?? ''),
            slug: isset($data['slug']) ? (string) $data['slug'] : null,
            summary: isset($data['summary']) ? (string) $data['summary'] : null,
            version: isset($data['version']) ? (string) $data['version'] : 'v1',
            status: KnowledgeBaseArticleStatus::tryFrom((string) ($data['status'] ?? '')) ?? KnowledgeBaseArticleStatus::Draft,
            isAiReadable: (bool) ($data['is_ai_readable'] ?? true),
        )));
    }

    #[Override]
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label(__('capell-knowledge-base::generic.admin.actions.create_article'));
    }
}

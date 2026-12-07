<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\Pages;

use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListKnowledgeBaseArticles extends ListRecords
{
    protected static string $resource = KnowledgeBaseArticleResource::class;

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $draftCount = self::getResource()::getEloquentQuery()
            ->reorder()
            ->where('status', KnowledgeBaseArticleStatus::Draft)
            ->count();

        return [
            'all' => Tab::make(__('capell-knowledge-base::generic.admin.tabs.all')),
            'draft' => Tab::make(__('capell-knowledge-base::generic.article_status.draft'))
                ->badge($draftCount ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', KnowledgeBaseArticleStatus::Draft)),
            'published' => Tab::make(__('capell-knowledge-base::generic.article_status.published'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', KnowledgeBaseArticleStatus::Published)),
        ];
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('capell-knowledge-base::generic.admin.actions.create_article')),
        ];
    }
}

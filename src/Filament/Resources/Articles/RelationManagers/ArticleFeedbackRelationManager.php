<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\RelationManagers;

use Capell\KnowledgeBase\Actions\ModerateKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;

final class ArticleFeedbackRelationManager extends RelationManager
{
    protected static string $relationship = 'feedback';

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('capell-knowledge-base::generic.admin.relations.feedback');
    }

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                IconColumn::make('helpful')->boolean()
                    ->label(__('capell-knowledge-base::generic.admin.feedback.helpful')),
                TextColumn::make('comment')->wrap()
                    ->label(__('capell-knowledge-base::generic.admin.feedback.comment')),
                TextColumn::make('moderation_status')->badge()
                    ->label(__('capell-knowledge-base::generic.admin.feedback.moderation_status')),
                TextColumn::make('submitted_at')->dateTime()->sortable()
                    ->label(__('capell-knowledge-base::generic.admin.feedback.submitted_at')),
                TextColumn::make('moderated_at')->dateTime()
                    ->label(__('capell-knowledge-base::generic.admin.feedback.moderated_at')),
            ])
            ->filters([
                SelectFilter::make('moderation_status')
                    ->label(__('capell-knowledge-base::generic.admin.feedback.moderation_status'))
                    ->options(KnowledgeBaseFeedbackModerationStatus::class),
            ])
            ->recordActions([
                $this->reviewAction('approve_feedback', KnowledgeBaseFeedbackModerationStatus::Approved),
                $this->reviewAction('reject_feedback', KnowledgeBaseFeedbackModerationStatus::Rejected),
            ]);
    }

    private function canReview(KnowledgeBaseArticleFeedback $feedback): bool
    {
        $owner = $this->getOwnerRecord();
        $ownerKey = $owner->getKey();

        return (is_int($ownerKey) || is_string($ownerKey))
            && (string) $feedback->article_id === (string) $ownerKey
            && Gate::allows('update', $owner);
    }

    private function reviewAction(string $name, KnowledgeBaseFeedbackModerationStatus $status): Action
    {
        return Action::make($name)
            ->label(__('capell-knowledge-base::generic.admin.feedback.' . $name))
            ->requiresConfirmation()
            ->modalDescription(__('capell-knowledge-base::generic.admin.feedback.' . $name . '_description'))
            ->authorize(fn (KnowledgeBaseArticleFeedback $record): bool => $this->canReview($record))
            ->action(function (KnowledgeBaseArticleFeedback $record) use ($status): void {
                /** @var KnowledgeBaseArticle $article */
                $article = $this->getOwnerRecord();
                ModerateKnowledgeBaseArticleFeedbackAction::run($article, $record, $status);
            });
    }
}

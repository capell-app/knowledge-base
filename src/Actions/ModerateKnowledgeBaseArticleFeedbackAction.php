<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static KnowledgeBaseArticleFeedback run(KnowledgeBaseArticle $article, KnowledgeBaseArticleFeedback $feedback, KnowledgeBaseFeedbackModerationStatus $status)
 */
final class ModerateKnowledgeBaseArticleFeedbackAction
{
    use AsFake;
    use AsObject;

    public function handle(
        KnowledgeBaseArticle $article,
        KnowledgeBaseArticleFeedback $feedback,
        KnowledgeBaseFeedbackModerationStatus $status,
    ): KnowledgeBaseArticleFeedback {
        Gate::authorize('update', $article);
        $articleKey = $article->getKey();
        abort_unless((is_int($articleKey) || is_string($articleKey)) && (string) $feedback->article_id === (string) $articleKey, 403);

        $feedback->forceFill([
            'moderation_status' => $status,
            'moderated_at' => $status === KnowledgeBaseFeedbackModerationStatus::Pending ? null : now(),
        ])->save();

        return $feedback;
    }
}

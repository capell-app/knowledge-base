<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\KnowledgeBaseArticleFeedbackSummaryData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use UnexpectedValueException;

/**
 * @method static KnowledgeBaseArticleFeedbackSummaryData run(KnowledgeBaseArticle $article)
 */
final class BuildKnowledgeBaseArticleFeedbackSummaryAction
{
    use AsFake;
    use AsObject;

    public static function cacheKey(int $articleId): string
    {
        return 'knowledge-base:article-feedback-counts:' . $articleId;
    }

    public function handle(KnowledgeBaseArticle $article): KnowledgeBaseArticleFeedbackSummaryData
    {
        $articleKey = $article->getKey();
        if (! is_numeric($articleKey)) {
            throw new UnexpectedValueException('Knowledge base article keys must be numeric.');
        }

        // Plain counts, not the summary itself: Laravel's default cache setting cannot read an object back.
        /** @var array{feedback: int, helpful: int} $counts */
        $counts = Cache::remember(
            self::cacheKey((int) $articleKey),
            now()->addMinutes(5),
            static fn (): array => [
                'feedback' => KnowledgeBaseArticleFeedback::query()
                    ->where('article_id', $article->getKey())
                    ->where('moderation_status', '!=', KnowledgeBaseFeedbackModerationStatus::Rejected)
                    ->count(),
                'helpful' => KnowledgeBaseArticleFeedback::query()
                    ->where('article_id', $article->getKey())
                    ->where('moderation_status', '!=', KnowledgeBaseFeedbackModerationStatus::Rejected)
                    ->where('helpful', true)
                    ->count(),
            ],
        );

        return new KnowledgeBaseArticleFeedbackSummaryData(
            feedbackCount: $counts['feedback'],
            helpfulFeedbackCount: $counts['helpful'],
        );
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static void run(int $articleId)
 */
final class ForgetKnowledgeBaseArticleFeedbackSummaryAction
{
    use AsFake;
    use AsObject;

    public function handle(int $articleId): void
    {
        Cache::forget(BuildKnowledgeBaseArticleFeedbackSummaryAction::cacheKey($articleId));
    }
}

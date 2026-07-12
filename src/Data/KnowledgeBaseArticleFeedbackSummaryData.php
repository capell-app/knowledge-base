<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Data;

use Spatie\LaravelData\Data;

final class KnowledgeBaseArticleFeedbackSummaryData extends Data
{
    public function __construct(
        public readonly int $feedbackCount,
        public readonly int $helpfulFeedbackCount,
    ) {}

    public function helpfulFeedbackPercentage(): ?int
    {
        if ($this->feedbackCount === 0) {
            return null;
        }

        return (int) round(($this->helpfulFeedbackCount / $this->feedbackCount) * 100);
    }
}

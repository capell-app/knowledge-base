<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Data;

use Spatie\LaravelData\Data;

final class KnowledgeBaseArticleAvailabilityData extends Data
{
    public function __construct(
        public readonly string $reason,
        public readonly ?string $publicPath = null,
    ) {}

    public function label(): string
    {
        return (string) __('capell-knowledge-base::generic.admin.availability.' . $this->reason);
    }
}

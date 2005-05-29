<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Data;

use Spatie\LaravelData\Data;

final class SeedKnowledgeBaseDemoData extends Data
{
    public function __construct(
        public readonly bool $force = false,
    ) {}
}

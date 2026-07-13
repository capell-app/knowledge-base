<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Console\Commands;

use Capell\KnowledgeBase\Actions\PruneKnowledgeBaseHistoryAction;
use Illuminate\Console\Command;

final class PruneKnowledgeBaseHistoryCommand extends Command
{
    protected $signature = 'capell:knowledge-base:prune';

    protected $description = 'Prune expired Knowledge Base feedback and surplus article versions.';

    public function handle(): int
    {
        $count = PruneKnowledgeBaseHistoryAction::run();
        $this->components->info((string) __('capell-knowledge-base::generic.retention_pruned', [
            'count' => is_int($count) ? $count : 0,
        ]));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Console\Commands;

use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Illuminate\Console\Command;
use Throwable;

final class SeedKnowledgeBaseScreenshotFixtureCommand extends Command
{
    protected $signature = 'capell:knowledge-base-screenshot-fixture {--force : Confirm an intentional disposable screenshot seed}';

    protected $description = 'Seed Knowledge Base record state for an explicit disposable screenshot run';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to seed screenshot fixtures without --force.');

            return self::FAILURE;
        }

        try {
            SeedKnowledgeBaseScreenshotFixtureAction::run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Knowledge Base screenshot fixture initialized.');

        return self::SUCCESS;
    }
}

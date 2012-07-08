<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Console\Commands;

use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseDemoAction;
use Capell\KnowledgeBase\Data\SeedKnowledgeBaseDemoData;
use Illuminate\Console\Command;

final class DemoCommand extends Command
{
    protected $signature = 'capell:knowledge-base-demo {--sites=} {--languages=} {--force}';

    protected $description = 'Seed Knowledge Base demo collections, articles, relations, and feedback.';

    public function handle(): int
    {
        $siteNames = $this->parseSiteNames();
        $languageCodes = $this->parseLanguageCodes();
        $force = (bool) $this->option('force');

        $this->line(__('capell-knowledge-base::generic.demo.seeding', [
            'mode' => $force
                ? __('capell-knowledge-base::generic.demo.force_mode')
                : __('capell-knowledge-base::generic.demo.standard_mode'),
        ]));
        $this->line(__('capell-knowledge-base::generic.demo.compatibility_context', [
            'sites' => $siteNames === []
                ? __('capell-knowledge-base::generic.demo.all_sites')
                : __('capell-knowledge-base::generic.demo.sites', ['names' => implode(', ', $siteNames)]),
            'languages' => $languageCodes === []
                ? __('capell-knowledge-base::generic.demo.all_languages')
                : __('capell-knowledge-base::generic.demo.languages', ['codes' => implode(', ', $languageCodes)]),
        ]));

        SeedKnowledgeBaseDemoAction::run(new SeedKnowledgeBaseDemoData(force: $force));

        $this->components->info(__('capell-knowledge-base::generic.demo.ready'));

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function parseSiteNames(): array
    {
        return $this->csvOption('sites');
    }

    /** @return list<string> */
    private function parseLanguageCodes(): array
    {
        return array_map(
            strtolower(...),
            $this->csvOption('languages'),
        );
    }

    /**
     * @return list<string>
     */
    private function csvOption(string $option): array
    {
        $value = $this->option($option);

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            static fn (string $item): bool => $item !== '',
        ));
    }
}

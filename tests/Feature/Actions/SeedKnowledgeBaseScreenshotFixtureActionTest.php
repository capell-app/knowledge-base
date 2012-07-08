<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\SeedKnowledgeBaseScreenshotFixtureAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

uses(KnowledgeBaseTestCase::class);

function withKnowledgeBaseScreenshotFixtureEnvironment(Closure $callback): void
{
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    putenv('APP_ENV=testing');

    try {
        $callback();
    } finally {
        putenv('CAPELL_SCREENSHOT_FIXTURE');
        putenv('CAPELL_SCREENSHOT_APP_PATH');
        putenv('APP_ENV');
    }
}

it('seeds one published article with deterministic version history for the disposable screenshot app', function (): void {
    withKnowledgeBaseScreenshotFixtureEnvironment(function (): void {
        $first = SeedKnowledgeBaseScreenshotFixtureAction::run();
        $second = SeedKnowledgeBaseScreenshotFixtureAction::run();

        expect($second->getKey())->toBe($first->getKey())
            ->and(KnowledgeBaseArticle::query()->count())->toBe(5)
            ->and(KnowledgeBaseArticle::query()->orderBy('id')->value('id'))->toBe($first->getKey())
            ->and($second->status)->toBe(KnowledgeBaseArticleStatus::Published)
            ->and($second->versions()->count())->toBe(2)
            ->and($second->currentVersion?->version)->toBe('v2');
    });
});

it('refuses to seed outside the explicit disposable screenshot environment', function (): void {
    expect(fn (): KnowledgeBaseArticle => SeedKnowledgeBaseScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

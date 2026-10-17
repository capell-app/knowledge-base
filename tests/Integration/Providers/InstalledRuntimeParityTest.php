<?php

declare(strict_types=1);

use Capell\Search\Support\SearchableSourceRegistry;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Foundation\Application;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('knowledge-base');
});

it('registers translated search metadata in an already resolved optional registry', function (): void {
    InstalledRuntimeState::run(static function (): void {
        $app = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('knowledge-base'), true, static function (Application $app): void {
            $app->singleton(SearchableSourceRegistry::class);
            $app->make(SearchableSourceRegistry::class);
        }, sourceRoot: dirname(__DIR__, 3));
        $source = $app->make(SearchableSourceRegistry::class)->get('knowledge-base');

        expect($source)->not->toBeNull()
            ->and($source?->label)->toBe('Knowledge base articles');
    });
});

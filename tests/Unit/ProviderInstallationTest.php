<?php

declare(strict_types=1);

use Capell\Core\Data\VendorAssetData;
use Capell\Core\Enums\VendorAssetEnum;
use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\Tests\Support\PackageInstallationTestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

it('activates installed runtime once after metadata has already booted', function (): void {
    $sources = static fn (): array => CapellCore::getVendorAssetsForType(VendorAssetEnum::TailwindSource)
        ->filter(static fn (VendorAssetData $asset): bool => $asset->packageName === KnowledgeBaseServiceProvider::$packageName)
        ->pluck('value')
        ->all();

    PackageInstallationTestCase::assertFreshInstalledBoot('knowledge-base', static function (Application $app) use ($sources): void {
        expect($sources())->toBe(['resources/views/**/*.blade.php']);
    });

    PackageInstallationTestCase::assertInProcessInstallation('knowledge-base', function (Application $app, Closure $refresh) use ($sources): void {
        $finder = $app->make(Factory::class)->getFinder();
        throw_unless($finder instanceof FileViewFinder, RuntimeException::class);
        expect(CapellCore::getModels())->not->toHaveKey('KnowledgeBaseArticle')
            ->and($sources())->toBe([]);
        $refresh();
        expect($sources())->toBe(['resources/views/**/*.blade.php'])
            ->and(CapellCore::getModels())->toHaveKey('KnowledgeBaseArticle')
            ->and(CapellCore::getProtectedTables())->toContain('knowledge_base_articles')
            ->and(collect($app->make(Router::class)->getRoutes()->getRoutes())->map(fn (Route $route): ?string => $route->getName())->all())->toContain('capell-knowledge-base.index');

        $schedule = $app->make(Schedule::class);
        $scheduledEvents = $schedule->events();
        $listeners = $app->make(Dispatcher::class)->getRawListeners();
        $views = $finder->getHints();
        $refresh();
        expect($sources())->toBe(['resources/views/**/*.blade.php'])
            ->and($app->make(Dispatcher::class)->getRawListeners())->toBe($listeners)
            ->and($finder->getHints())->toBe($views)
            ->and($schedule->events())->toBe($scheduledEvents);
    });
});

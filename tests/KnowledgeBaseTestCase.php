<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Tests;

use Aimeos\Nestedset\NestedSetServiceProvider;
use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Macros\BlueprintMacros;
use Capell\Core\Providers\CapellServiceProvider;
use Capell\Core\Support\CapellCoreManager;
use Capell\DiscoveryFoundation\Providers\DiscoveryFoundationServiceProvider;
use Capell\Frontend\Providers\FrontendServiceProvider;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\Tests\Support\Concerns\IsolatesTestbenchPaths;
use Capell\Tests\Support\Concerns\RecordsInstalledPackageLifecycles;
use Filament\FilamentServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Livewire\LivewireServiceProvider;
use Lorisleiva\Actions\ActionServiceProvider;
use Orchestra\Testbench\TestCase;
use Override;
use Spatie\LaravelData\LaravelDataServiceProvider;

abstract class KnowledgeBaseTestCase extends TestCase
{
    use IsolatesTestbenchPaths;
    use RecordsInstalledPackageLifecycles;
    use RefreshDatabase;

    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            CapellServiceProvider::class,
            FrontendServiceProvider::class,
            DiscoveryFoundationServiceProvider::class,
            NestedSetServiceProvider::class,
            ActionServiceProvider::class,
            FilamentShieldServiceProvider::class,
            LivewireServiceProvider::class,
            FilamentServiceProvider::class,
            LaravelDataServiceProvider::class,
            KnowledgeBaseServiceProvider::class,
        ];
    }

    #[Override]
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        /** @var array<string, mixed> $permissionConfig */
        $permissionConfig = require dirname(__DIR__, 3) . '/vendor/spatie/laravel-permission/config/permission.php';

        $app->singleton(CapellCoreManager::class);

        Config::set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('database.connections.sqlite.url');
        Config::set('permission', $permissionConfig);
        Config::set('capell-knowledge-base.public_path_prefix', 'docs');
        Config::set('capell-knowledge-base.default_search_weight', 50);
        Config::set('capell-knowledge-base.feedback.hash_salt', 'knowledge-base-test');
        Blueprint::mixin(new BlueprintMacros);
        CapellCore::forcePackageInstalled(DiscoveryFoundationServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(KnowledgeBaseServiceProvider::$packageName);
    }
}

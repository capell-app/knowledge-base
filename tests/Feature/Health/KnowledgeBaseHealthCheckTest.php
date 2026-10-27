<?php

declare(strict_types=1);

use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\KnowledgeBase\Health\KnowledgeBaseHealthCheck;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('passes when package storage and code surfaces are discoverable', function (): void {
    $diagnostics = KnowledgeBaseHealthCheck::runDiagnostics();

    expect(KnowledgeBaseHealthCheck::passed())->toBeTrue()
        ->and($diagnostics)->toHaveCount(5)
        ->and($diagnostics->every(static fn (DoctorCheckResultData $result): bool => $result->passed))->toBeTrue()
        ->and($diagnostics->pluck('id')->all())->toBe([
            'legacy.knowledge.base.storage.tables',
            'legacy.knowledge.base.models',
            'legacy.knowledge.base.actions',
            'legacy.knowledge.base.admin.resources',
            'legacy.knowledge.base.providers',
        ]);
});

it('fails the storage tables check when a required table is missing', function (): void {
    Schema::drop('knowledge_base_articles');

    $diagnostics = KnowledgeBaseHealthCheck::runDiagnostics();
    $storageResult = $diagnostics->firstOrFail(
        static fn (DoctorCheckResultData $result): bool => $result->id === 'legacy.knowledge.base.storage.tables',
    );

    expect(KnowledgeBaseHealthCheck::passed())->toBeFalse()
        ->and($storageResult->passed)->toBeFalse()
        ->and($storageResult->message)->toContain('knowledge_base_articles')
        ->and($storageResult->remediation)->not->toBeNull();
});

it('reports discoverable domain actions, admin resources, and providers', function (): void {
    $check = new KnowledgeBaseHealthCheck;

    expect($check->actionsDiscoverableCheck()->passed)->toBeTrue()
        ->and($check->actionsDiscoverableCheck()->message)->toBe(__('capell-knowledge-base::generic.health.actions.passed'))
        ->and($check->adminResourcesDiscoverableCheck()->passed)->toBeTrue()
        ->and($check->adminResourcesDiscoverableCheck()->message)->toBe(__('capell-knowledge-base::generic.health.admin_resources.passed'))
        ->and($check->providersDiscoverableCheck()->passed)->toBeTrue()
        ->and($check->providersDiscoverableCheck()->message)->toBe(__('capell-knowledge-base::generic.health.providers.passed'));
});

it('recreates and rolls back the real storage schema including its circular version foreign key', function (): void {
    $migration = require dirname(__DIR__, 3) . '/database/migrations/2026_05_31_000001_create_knowledge_base_tables.php';
    assert($migration instanceof Migration);
    assert(method_exists($migration, 'up') && method_exists($migration, 'down'));
    $tables = [
        'knowledge_base_collections',
        'knowledge_base_articles',
        'knowledge_base_article_versions',
        'knowledge_base_article_feedback',
        'knowledge_base_related_articles',
    ];

    // Testbench has already installed the package; start from its public rollback.
    $migration->down();
    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    for ($cycle = 0; $cycle < 2; $cycle++) {
        $migration->up();
        foreach ($tables as $table) {
            expect(Schema::hasTable($table))->toBeTrue();
        }

        $versionKeys = array_values(array_filter(
            Schema::getForeignKeys('knowledge_base_articles'),
            static fn (array $key): bool => $key['columns'] === ['current_version_id'],
        ));
        expect($versionKeys)->toHaveCount(1)
            ->and($versionKeys[0]['foreign_table'])->toBe('knowledge_base_article_versions')
            ->and($versionKeys[0]['foreign_columns'])->toBe(['id'])
            ->and($versionKeys[0]['on_delete'])->toBe('set null')
            ->and(KnowledgeBaseHealthCheck::passed())->toBeTrue();

        $migration->down();
        foreach ($tables as $table) {
            expect(Schema::hasTable($table))->toBeFalse();
        }
    }
});

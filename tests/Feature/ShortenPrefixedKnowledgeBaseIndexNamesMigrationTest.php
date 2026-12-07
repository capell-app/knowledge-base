<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Capell\Tests\Support\PrefixedIndexRenameScenario;
use Capell\Tests\Support\RequestedServerDatabase;
use Illuminate\Support\Facades\DB;

uses(KnowledgeBaseTestCase::class);

/** @return list<array{string, list<string>, string}> base table, columns, index type of each long name under capell_ */
function knowledgeBaseLongIndexNames(): array
{
    return [
        ['knowledge_base_article_versions', ['author_type', 'author_id'], 'index'],
        ['knowledge_base_article_feedback', ['article_version_id'], 'foreign'],
        ['knowledge_base_related_articles', ['related_article_id'], 'foreign'],
    ];
}

function runKnowledgeBaseShortenIndexNamesMigration(): void
{
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_12_06_000001_shorten_prefixed_knowledge_base_index_names.php';
    $migration->up();
}

afterEach(function (): void {
    RequestedServerDatabase::restore(static fn () => PrefixedIndexRenameScenario::drop(knowledgeBaseLongIndexNames()));
});

it('renames the long knowledge base index names a prefixed install holds to the names a fresh install gets, once', function (bool $truncated): void {
    $driver = RequestedServerDatabase::use();
    $expected = PrefixedIndexRenameScenario::create(knowledgeBaseLongIndexNames(), $truncated);

    // Every name fits once truncated to 63; whole names over 64 cannot exist on MySQL or MariaDB. SQLite keeps no
    // foreign-key names, so a package whose long names are all foreign keys is proven on the other databases.
    expect($truncated && ($driver !== 'sqlite' || array_diff(array_column(knowledgeBaseLongIndexNames(), 2), ['foreign']) !== []) ? array_merge(...array_values($expected['indexes']), ...array_values($expected['foreign'])) : [true])->not->toBeEmpty();

    runKnowledgeBaseShortenIndexNamesMigration();
    $renamed = PrefixedIndexRenameScenario::names(knowledgeBaseLongIndexNames());
    runKnowledgeBaseShortenIndexNamesMigration();

    expect($driver)->toBe(in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true) ? getenv('DB_CONNECTION') : 'sqlite')
        ->and($renamed)->toBe($expected)
        ->and(PrefixedIndexRenameScenario::names(knowledgeBaseLongIndexNames()))->toBe($renamed);
})->with([
    'whole names, as SQLite keeps them and MySQL keeps those of 64 characters' => false,
    'names PostgreSQL truncated to 63 characters' => true,
]);

it('changes no schema on an install without a table prefix', function (): void {
    config(['capell.database.table_prefix' => '']);
    DB::enableQueryLog();

    runKnowledgeBaseShortenIndexNamesMigration();

    expect(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => preg_match('/^\s*(alter|create|drop)\b/i', $query) === 1))->toBe([]);
});

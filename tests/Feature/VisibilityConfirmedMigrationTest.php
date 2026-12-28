<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once dirname(__DIR__) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

/*
 * Runs on SQLite. Set KNOWLEDGE_BASE_MIGRATION_SERVER to mysql, mariadb or pgsql, and DB_HOST, DB_PORT, DB_USERNAME
 * and DB_PASSWORD to a disposable server, to run it there. It makes a database of its own and drops it.
 */
beforeEach(function (): void {
    $this->original = DB::getDefaultConnection();
    $this->server = getenv('KNOWLEDGE_BASE_MIGRATION_SERVER') ?: null;

    if ($this->server === null) {
        config()->set('database.connections.visibility_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        DB::setDefaultConnection('visibility_test');

        return;
    }

    expect($this->server)->toBeIn(['mysql', 'mariadb', 'pgsql']);
    $this->database = 'capell_test_visibility_' . bin2hex(random_bytes(6));
    $settings = [
        'driver' => $this->server, 'host' => getenv('DB_HOST'), 'port' => getenv('DB_PORT'), 'prefix' => '',
        'username' => getenv('DB_USERNAME'), 'password' => getenv('DB_PASSWORD'),
    ] + ($this->server === 'pgsql'
        ? ['charset' => 'utf8', 'search_path' => 'public', 'sslmode' => 'prefer']
        : ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true]);
    config()->set('database.connections.visibility_server', $settings + ['database' => $this->server === 'pgsql' ? 'postgres' : null]);
    config()->set('database.connections.visibility_test', $settings + ['database' => $this->database]);
    DB::connection('visibility_server')->statement('CREATE DATABASE ' . $this->database);
    DB::setDefaultConnection('visibility_test');
});

afterEach(function (): void {
    DB::purge('visibility_test');
    DB::setDefaultConnection($this->original);

    if ($this->server === null) {
        return;
    }

    DB::connection('visibility_server')->statement('DROP DATABASE ' . $this->database);
    DB::purge('visibility_server');
});

it('adds the confirmed date to a table with rows, twice over, and leaves every visibility alone', function (): void {
    expect(DB::connection()->getDriverName())->toBe($this->server ?? 'sqlite');
    $directory = dirname(__DIR__, 2) . '/database/migrations/';
    (require $directory . '2026_05_31_000001_create_knowledge_base_tables.php')->up();
    $row = static fn (string $key, bool $public): array => ['key' => $key, 'title' => $key, 'slug' => $key, 'sort_order' => 0, 'is_public' => $public, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-01-02 03:04:05'];
    DB::table('knowledge_base_collections')->insert([$row('handbook', true), $row('salaries', false)]);
    $migration = require $directory . '2026_12_24_000001_add_visibility_confirmed_at_to_knowledge_base_collections.php';

    $migration->up();
    expect(DB::table('knowledge_base_collections')->whereNotNull('visibility_confirmed_at')->count())->toBe(0);

    DB::table('knowledge_base_collections')->where('key', 'handbook')->update(['visibility_confirmed_at' => '2040-01-02 03:04:05']);
    $migration->up();
    $rows = DB::table('knowledge_base_collections')->orderBy('key')->get()->map(static fn (object $row): array => (array) $row)->all();

    expect(array_map(boolval(...), array_column($rows, 'is_public')))->toBe([true, false])
        ->and((string) $rows[0]['visibility_confirmed_at'])->toStartWith('2040-01-02 03:04:05')
        ->and($rows[1]['visibility_confirmed_at'])->toBeNull()
        ->and((string) $rows[0]['updated_at'])->toStartWith('2026-01-02 03:04:05');

    $migration->down();
    $migration->down();

    expect(Schema::hasColumn('knowledge_base_collections', 'visibility_confirmed_at'))->toBeFalse()
        ->and(DB::table('knowledge_base_collections')->count())->toBe(2);
});

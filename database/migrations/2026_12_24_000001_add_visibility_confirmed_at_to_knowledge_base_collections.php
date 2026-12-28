<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Collections that are there already stay unconfirmed: earlier versions stored "Private" as public,
     * and nothing says which ones were meant to be private.
     */
    public function up(): void
    {
        $table = TableName::resolve('knowledge_base_collections');

        if (! Schema::hasTable($table) || Schema::hasColumn($table, 'visibility_confirmed_at')) {
            return;
        }

        Schema::table($table, static function (Blueprint $table): void {
            $table->dateTime('visibility_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        $table = TableName::resolve('knowledge_base_collections');

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'visibility_confirmed_at')) {
            return;
        }

        Schema::table($table, static function (Blueprint $table): void {
            $table->dropColumn('visibility_confirmed_at');
        });
    }
};

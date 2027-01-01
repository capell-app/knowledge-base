<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A deleted article or collection goes to the bin first, from where it can come back. */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->tables() as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                // capell-security-scan: dynamic-table adds the bin to the tables listed in tables()
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->softDeletes()->index($table . '_bin_index'));
            }
        }
    }

    public function down(): void
    {
        // Without a bin these would be on the site again, so what is in it is archived or made private instead.
        $hidden = [['status' => KnowledgeBaseArticleStatus::Archived->value], ['is_public' => false]];

        foreach ($this->tables() as $position => $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'deleted_at')) {
                continue;
            }

            DB::table($table)->whereNotNull('deleted_at')->update($hidden[$position]);
            // capell-security-scan: dynamic-table drops the bin of the tables listed in tables()
            Schema::table($table, static function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropIndex($table . '_bin_index');
                $blueprint->dropSoftDeletes();
            });
        }
    }

    /** @return array{string, string} */
    private function tables(): array
    {
        return [TableName::resolve('knowledge_base_articles'), TableName::resolve('knowledge_base_collections')];
    }
};

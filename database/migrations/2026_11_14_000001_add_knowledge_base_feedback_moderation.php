<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = TableName::resolve('knowledge_base_article_feedback');

        if (! Schema::hasColumn($tableName, 'moderation_status')) {
            Schema::table($tableName, static function (Blueprint $table): void {
                $table->string('moderation_status', 16)->default('pending');
            });
        }

        if (! Schema::hasColumn($tableName, 'moderated_at')) {
            Schema::table($tableName, static function (Blueprint $table): void {
                $table->timestamp('moderated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        $tableName = TableName::resolve('knowledge_base_article_feedback');

        foreach (['moderation_status', 'moderated_at'] as $column) {
            if (Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};

<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(TableName::resolve('knowledge_base_article_feedback'), function (Blueprint $table): void {
            $table->string('deduplication_key', 64)->nullable()->after('visitor_hash');
        });

        $this->deduplicateExistingFeedback();

        Schema::table(TableName::resolve('knowledge_base_article_feedback'), function (Blueprint $table): void {
            $table->unique('deduplication_key', TableName::namedIndex('knowledge_base_article_feedback', 'knowledge_base_article_feedback_deduplication_unique'));
        });
    }

    public function down(): void
    {
        Schema::table(TableName::resolve('knowledge_base_article_feedback'), function (Blueprint $table): void {
            $table->dropUnique(TableName::namedIndex('knowledge_base_article_feedback', 'knowledge_base_article_feedback_deduplication_unique'));
            $table->dropColumn('deduplication_key');
        });
    }

    private function deduplicateExistingFeedback(): void
    {
        /** @var array<string, true> $seenKeys */
        $seenKeys = [];

        $feedbackRows = DB::table(TableName::resolve('knowledge_base_article_feedback'))
            ->select(['id', 'article_id', 'article_version_id', 'visitor_hash'])
            ->whereNotNull('visitor_hash')
            ->orderBy('id')
            ->lazyById(500);

        foreach ($feedbackRows as $feedbackRow) {
            $deduplicationKey = $this->deduplicationKey(
                articleId: (int) $feedbackRow->article_id,
                articleVersionId: $feedbackRow->article_version_id === null ? null : (int) $feedbackRow->article_version_id,
                visitorHash: (string) $feedbackRow->visitor_hash,
            );

            if (isset($seenKeys[$deduplicationKey])) {
                DB::table(TableName::resolve('knowledge_base_article_feedback'))
                    ->where('id', (int) $feedbackRow->id)
                    ->delete();

                continue;
            }

            DB::table(TableName::resolve('knowledge_base_article_feedback'))
                ->where('id', (int) $feedbackRow->id)
                ->update(['deduplication_key' => $deduplicationKey]);

            $seenKeys[$deduplicationKey] = true;
        }
    }

    private function deduplicationKey(int $articleId, ?int $articleVersionId, string $visitorHash): string
    {
        return hash('sha256', implode(':', [
            (string) $articleId,
            $articleVersionId === null ? 'none' : (string) $articleVersionId,
            $visitorHash,
        ]));
    }
};

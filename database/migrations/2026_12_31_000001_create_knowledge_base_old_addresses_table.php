<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The addresses that published articles had before, so that they can lead to the present ones. */
return new class extends Migration
{
    public function up(): void
    {
        if (TableName::existsAndIsOwned('knowledge_base_old_addresses', basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve('knowledge_base_old_addresses'), function (Blueprint $table): void {
            $table->id();
            $table->string('collection_slug');
            $table->string('article_slug');
            $table->foreignId('article_id')->constrained(TableName::resolve('knowledge_base_articles'), indexName: TableName::index('knowledge_base_old_addresses', 'article_id', 'foreign'))->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['collection_slug', 'article_slug'], TableName::namedIndex('knowledge_base_old_addresses', 'knowledge_base_old_address_unique'));
            $table->index('article_id', TableName::index('knowledge_base_old_addresses', 'article_id', 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('knowledge_base_old_addresses'));
    }
};

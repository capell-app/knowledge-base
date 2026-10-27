<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Health\KnowledgeBaseHealthCheck;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

uses(KnowledgeBaseTestCase::class);

it('keeps diagnostic identities while naming checks by package and purpose', function (): void {
    $results = KnowledgeBaseHealthCheck::runDiagnostics();
    $existingIds = [
        'legacy.knowledge.base.storage.tables',
        'legacy.knowledge.base.models',
        'legacy.knowledge.base.actions',
        'legacy.knowledge.base.admin.resources',
        'legacy.knowledge.base.providers',
    ];

    expect($results)->not->toBeEmpty();

    foreach ($results as $result) {
        expect($result->label)->toStartWith('Knowledge Base: ')
            ->not->toMatch('/morph|contributor|registry|binding|runtime surfaces/i');
        expect($existingIds)->toContain($result->id);
    }
});

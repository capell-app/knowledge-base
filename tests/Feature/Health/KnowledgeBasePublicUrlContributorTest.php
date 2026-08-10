<?php

declare(strict_types=1);

use Capell\DiscoveryFoundation\Contracts\PublicUrlContributor;
use Capell\KnowledgeBase\Support\PublicUrls\KnowledgeBasePublicUrlContributor;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('registers the knowledge base public URL contributor with the shared registry', function (): void {
    $contributors = collect(app()->tagged(PublicUrlContributor::TAG));
    $knowledgeBaseContributor = $contributors->first(
        static fn (mixed $contributor): bool => $contributor instanceof KnowledgeBasePublicUrlContributor,
    );

    expect($contributors->contains(
        static fn (mixed $contributor): bool => $contributor instanceof KnowledgeBasePublicUrlContributor,
    ))->toBeTrue()
        ->and($knowledgeBaseContributor)->toBeInstanceOf(KnowledgeBasePublicUrlContributor::class);
});

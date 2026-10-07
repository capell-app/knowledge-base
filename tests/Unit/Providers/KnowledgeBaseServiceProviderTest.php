<?php

declare(strict_types=1);

use Capell\Core\Enums\VendorAssetEnum;
use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('registers knowledge base views as Tailwind build sources', function (): void {
    $sources = CapellCore::getVendorAssetsForType(VendorAssetEnum::TailwindSource)
        ->filter(fn (object $asset): bool => $asset->packageName === KnowledgeBaseServiceProvider::$packageName)
        ->pluck('value')
        ->all();

    expect($sources)->toContain('resources/views/**/*.blade.php');
});

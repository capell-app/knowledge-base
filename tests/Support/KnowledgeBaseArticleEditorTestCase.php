<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Tests\Support;

use Capell\Core\Facades\CapellCore;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\Tests\Packages\PackagesTestCase;
use Override;

abstract class KnowledgeBaseArticleEditorTestCase extends PackagesTestCase
{
    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return array_values([...parent::getPackageProviders($app), KnowledgeBaseServiceProvider::class]);
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);
        CapellCore::forcePackageInstalled(KnowledgeBaseServiceProvider::$packageName);
    }
}

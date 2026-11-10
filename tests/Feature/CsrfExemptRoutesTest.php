<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Capell\Tests\Support\CsrfExemptRoutes;

uses(KnowledgeBaseTestCase::class);

it('reaches every CSRF-exempt endpoint without a CSRF token while CSRF protection is enforced', function (): void {
    CsrfExemptRoutes::assertDeclaredExemptionsHold('Capell\\KnowledgeBase\\Http\\Controllers\\');
});

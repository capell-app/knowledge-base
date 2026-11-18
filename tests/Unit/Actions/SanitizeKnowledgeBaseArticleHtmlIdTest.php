<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\SanitizeKnowledgeBaseArticleHtmlAction;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('keeps simple heading anchors and drops every other author id', function (): void {
    $html = (string) SanitizeKnowledgeBaseArticleHtmlAction::run(implode('', [
        '<h2 id="install-steps">Install</h2>',
        '<h4 id="' . str_repeat('a', 65) . '">Long anchor</h4>',
        '<h5 id="123">Numeric anchor</h5>',
        '<h3 id="bad id&quot;">Spaces</h3>',
        '<p id="location">Clobbers window.location lookups</p>',
        '<a id="currentScript" href="/docs">Link</a>',
        '<img id="body" src="/a.png" alt="x">',
    ]));

    expect($html)->toContain('<h2 id="install-steps">Install</h2>')
        ->and($html)->toContain('<h3>Spaces</h3>', '<h4>Long anchor</h4>', '<h5>Numeric anchor</h5>')
        ->and($html)->not->toContain('id="location"')
        ->and($html)->not->toContain('id="currentScript"')
        ->and($html)->not->toContain('id="body"');
});

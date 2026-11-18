<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\Core\Contracts\Security\SanitizesPublicHtml;
use Capell\Core\Enums\HtmlSanitizerProfile;
use Capell\Frontend\Support\SafeHtml;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Sanitises author-authored article HTML before it is rendered as raw markup on
 * the anonymous frontend. The public article body is emitted via Blade
 * `{!! !!}` in `resources/views/article.blade.php`, so any unsanitised
 * `<script>`, `<iframe>`, or inline event handler authored in the admin would
 * execute for every visitor (stored XSS). This action strips dangerous markup
 * while preserving the safe rich-text elements that legitimate documentation
 * relies on (headings, paragraphs, lists, links, images, tables, code, etc.).
 *
 * @method static SafeHtml run(string $html)
 */
final class SanitizeKnowledgeBaseArticleHtmlAction
{
    use AsFake;
    use AsObject;

    private const string ANCHOR_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

    public function handle(string $html): SafeHtml
    {
        return SafeHtml::sanitize(
            $html,
            fn (string $value): string => $this->withShortAnchors($this->sanitizer()->sanitize($value, HtmlSanitizerProfile::RichText)),
        );
    }

    /** Article anchors stay short enough to read in a URL; Core allows longer identifiers. */
    private function withShortAnchors(string $html): string
    {
        return (string) preg_replace_callback(
            '/\sid="([^"]*)"/',
            static fn (array $match): string => preg_match(self::ANCHOR_PATTERN, $match[1]) === 1 ? $match[0] : '',
            $html,
        );
    }

    private function sanitizer(): SanitizesPublicHtml
    {
        return resolve(SanitizesPublicHtml::class);
    }
}

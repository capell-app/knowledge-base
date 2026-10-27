<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static string run(KnowledgeBaseArticle $article)
 */
final class ResolveNextKnowledgeBaseArticleVersionLabelAction
{
    use AsFake;
    use AsObject;

    public function handle(KnowledgeBaseArticle $article): string
    {
        // Retrieved-model listeners need the identifier as well as the label.
        $latestVersion = $article->versions()->latest('id')->first()?->version;

        if (is_string($latestVersion) && preg_match('/^v(?<number>\d+)$/', $latestVersion, $matches) === 1) {
            return 'v' . ((int) $matches['number'] + 1);
        }

        return 'v' . ($article->versions()->count() + 1);
    }
}

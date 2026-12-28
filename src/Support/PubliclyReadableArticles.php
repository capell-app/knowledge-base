<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support;

use Capell\Core\Data\PublicRead\PublicPageReadCandidateData;
use Capell\Core\Support\PublicRead\PublicPageReadEligibilityRegistry;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Illuminate\Support\Collection;

/**
 * Leaves out the articles a stranger may not open at their own address. The
 * lists built from these are kept by shared caches and read by machines, so
 * they hold only what everyone may read.
 */
final readonly class PubliclyReadableArticles
{
    public function __construct(private PublicPageReadEligibilityRegistry $rules) {}

    /**
     * @param  Collection<array-key, KnowledgeBaseArticle>  $articles  with their collection
     * @return Collection<int, KnowledgeBaseArticle>
     */
    public function from(Collection $articles): Collection
    {
        $articles = $articles->values();
        $readable = $this->rules->allowsMany(array_values($articles->map(static fn (KnowledgeBaseArticle $article): PublicPageReadCandidateData => new PublicPageReadCandidateData(
            url: KnowledgeBasePublicPath::forArticle($article),
            publishedOn: request()->getSchemeAndHttpHost(),
        ))->all()));

        return $articles->filter(static fn (KnowledgeBaseArticle $article, int $position): bool => $readable[$position])->values();
    }
}

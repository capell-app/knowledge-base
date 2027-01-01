<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support\PublicUrls;

use Capell\Core\Actions\Content\ExtractTextContentAction;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\DiscoveryFoundation\Contracts\PublicUrlContributor;
use Capell\DiscoveryFoundation\Data\PublicUrlData;
use Capell\DiscoveryFoundation\Enums\PublicUrlContentType;
use Capell\KnowledgeBase\Actions\SanitizeKnowledgeBaseArticleHtmlAction;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Providers\KnowledgeBaseServiceProvider;
use Capell\KnowledgeBase\Support\KnowledgeBasePublicPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class KnowledgeBasePublicUrlContributor implements PublicUrlContributor
{
    /**
     * @return Collection<int, PublicUrlData>
     */
    public function publicUrls(): Collection
    {
        $articles = $this->publicArticles();

        // Every domain answers with the same articles. A site lists them once in each language, at its main domain.
        return SiteDomain::query()
            ->enabled()
            ->with(['site', 'language'])
            ->orderByDesc('default')
            ->orderBy('id')
            ->get()
            ->filter(fn (SiteDomain $domain): bool => $domain->site instanceof Site && $domain->language instanceof Language)
            ->unique(fn (SiteDomain $domain): string => $domain->site_id . '|' . $domain->language_id)
            ->flatMap(fn (SiteDomain $domain): Collection => $this->publicUrlsForDomain($domain, $articles))
            ->values();
    }

    /**
     * @return Collection<int, KnowledgeBaseArticle>
     */
    private function publicArticles(): Collection
    {
        return KnowledgeBaseArticle::query()
            ->where('status', KnowledgeBaseArticleStatus::Published->value)
            ->whereNotNull('published_at')
            ->whereNotNull('current_version_id')
            ->whereHas('collection', fn (Builder $query): Builder => $query->where('is_public', true))
            ->with(['collection', 'currentVersion'])
            ->orderBy('title')
            ->get()
            ->filter(fn (KnowledgeBaseArticle $article): bool => $article->collection instanceof KnowledgeBaseCollection && $article->currentVersion instanceof KnowledgeBaseArticleVersion)
            ->values()
            ->toBase();
    }

    /**
     * @param  Collection<int, KnowledgeBaseArticle>  $articles
     * @return Collection<int, PublicUrlData>
     */
    private function publicUrlsForDomain(SiteDomain $domain, Collection $articles): Collection
    {
        $site = $domain->site;
        $language = $domain->language;

        if (! $site instanceof Site || ! $language instanceof Language) {
            return collect();
        }

        return $articles
            ->map(fn (KnowledgeBaseArticle $article): PublicUrlData => new PublicUrlData(
                canonicalUrl: $this->canonicalUrl($domain, $article),
                sourcePackage: KnowledgeBaseServiceProvider::$packageName,
                site: $site,
                language: $language,
                routeName: 'capell-knowledge-base.article',
                lastModified: $article->currentVersion->published_at ?? $article->published_at,
                contentType: PublicUrlContentType::Article,
                isSitemapEligible: true,
                isAiDiscoveryEligible: true,
                priority: '0.7',
                changeFrequency: 'weekly',
                title: $article->currentVersion->title ?? $article->title,
                bodyText: $this->bodyText($article),
            ))
            ->values();
    }

    private function bodyText(KnowledgeBaseArticle $article): ?string
    {
        $html = '<p>' . e((string) $article->currentVersion?->summary) . '</p>'
            . SanitizeKnowledgeBaseArticleHtmlAction::run((string) $article->currentVersion?->body)->toHtml();
        // As much of an article as Search reads of a page.
        $text = trim(ExtractTextContentAction::run($html, 1000, decode: true));

        return $text === '' ? null : $text;
    }

    /** The help centre answers at the root of the domain, also where a language has a path of its own, such as /de. */
    private function canonicalUrl(SiteDomain $domain, KnowledgeBaseArticle $article): string
    {
        return rtrim($this->stringValue($domain->root_url), '/') . KnowledgeBasePublicPath::forArticle($article);
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}

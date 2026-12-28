<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Bridges;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\SiteDiscovery\Actions\RequestSiteSitemapRegenerationAction;
use Illuminate\Support\Facades\DB;

/**
 * Asks for new sitemaps when the public addresses of the Knowledge Base may have changed. Every site lists them.
 *
 * Site Discovery holds back repeated requests, so a save that touches several records makes one sitemap.
 */
final class KnowledgeBaseSitemapBridge
{
    private const string SITE_DISCOVERY = 'capell-app/site-discovery';

    /** Columns no visitor or search engine ever sees. */
    private const array INTERNAL = ['visibility_confirmed_at', 'updated_at'];

    public static function register(): void
    {
        foreach ([KnowledgeBaseCollection::class, KnowledgeBaseArticle::class] as $model) {
            $model::created(static fn (): null => self::request());
            $model::updated(static fn (KnowledgeBaseCollection|KnowledgeBaseArticle $record): null => array_diff(array_keys($record->getChanges()), self::INTERNAL) === []
                ? null
                : self::request());
            $model::deleted(static fn (): null => self::request());
        }
    }

    private static function request(): null
    {
        if (! CapellCore::isPackageAvailable('capell-app/site-discovery')) {
            return null;
        }

        // A sitemap made before the save is stored would hold the old addresses. The save itself is done by then,
        // so a queue that is out of reach is reported and does not turn it into an error.
        DB::afterCommit(static fn (): mixed => rescue(static fn (): mixed => RunUnderPackageAdmissionAction::run(self::SITE_DISCOVERY, static function (): void {
            // A plain loop: a site that needs no request answers false, which would end each() early.
            foreach (Site::query()->enabled()->lazyById() as $site) {
                rescue(static fn (): bool => RequestSiteSitemapRegenerationAction::run($site));
            }
        })));

        return null;
    }
}

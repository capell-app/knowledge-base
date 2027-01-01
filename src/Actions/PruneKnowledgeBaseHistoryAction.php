<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class PruneKnowledgeBaseHistoryAction
{
    use AsFake;
    use AsObject;

    public function handle(?int $retentionDays = null, ?int $versionsPerArticle = null): int
    {
        $retentionDays ??= $this->configuredInt('retention.days', 365);
        $versionsPerArticle ??= $this->configuredInt('retention.versions_per_article', 20);
        $cutoff = now()->subDays(max(1, $retentionDays));
        $deletedFeedback = KnowledgeBaseArticleFeedback::query()
            ->where('submitted_at', '<', $cutoff)
            ->delete();
        // An article in the bin can come back, with the words it had.
        $currentVersionIds = KnowledgeBaseArticle::withTrashed()
            ->whereNotNull('current_version_id')
            ->pluck('current_version_id')
            ->all();
        $articleIds = KnowledgeBaseArticleVersion::query()
            ->where('created_at', '<', $cutoff)
            ->distinct()
            ->pluck('article_id');

        foreach ($articleIds as $articleId) {
            $versionIds = KnowledgeBaseArticleVersion::query()
                ->where('article_id', $articleId)
                ->latest('id')
                ->offset(max(1, $versionsPerArticle))
                ->limit(500)
                ->pluck('id');

            $deletedVersions = KnowledgeBaseArticleVersion::query()
                ->whereKey($versionIds)
                ->where('created_at', '<', $cutoff)
                ->when($currentVersionIds !== [], fn (Builder $query): Builder => $query->whereNotIn('id', $currentVersionIds))
                ->delete();

            $deletedFeedback = (is_int($deletedFeedback) ? $deletedFeedback : 0)
                + (is_int($deletedVersions) ? $deletedVersions : 0);
        }

        return is_int($deletedFeedback) ? $deletedFeedback : 0;
    }

    private function configuredInt(string $key, int $default): int
    {
        $value = config("capell-knowledge-base.{$key}", $default);

        return is_numeric($value) ? (int) $value : $default;
    }
}

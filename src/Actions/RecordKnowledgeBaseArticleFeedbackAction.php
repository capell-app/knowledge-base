<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseFeedbackModerationStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Support\KnowledgeBaseArticleFeedbackIdentity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static KnowledgeBaseArticleFeedback run(RecordKnowledgeBaseArticleFeedbackData $data)
 */
final class RecordKnowledgeBaseArticleFeedbackAction
{
    use AsFake;
    use AsObject;

    public function handle(RecordKnowledgeBaseArticleFeedbackData $data): KnowledgeBaseArticleFeedback
    {
        $articleId = $this->integerModelKey($data->article->getKey());
        $visitorHash = KnowledgeBaseArticleFeedbackIdentity::visitorHash($data->visitorIdentifier);
        $articleVersionId = $this->nullableIntegerModelKey(
            $data->articleVersion?->getKey() ?? $data->article->current_version_id,
        );
        // Each browser keeps its own vote; the network address only identifies visitors without one.
        $visitorIdentityHash = KnowledgeBaseArticleFeedbackIdentity::isValidVisitorToken($data->visitorToken)
            ? KnowledgeBaseArticleFeedbackIdentity::nullableHash('visitor:' . $data->visitorToken)
            : $visitorHash;
        $deduplicationKey = $visitorIdentityHash === null
            ? null
            : KnowledgeBaseArticleFeedbackIdentity::deduplicationKey($articleId, $articleVersionId, $visitorIdentityHash);

        if ($deduplicationKey === null) {
            return $this->storeFeedback(new KnowledgeBaseArticleFeedback, $data, $articleId, $visitorHash, $articleVersionId, null);
        }

        try {
            return DB::transaction(function () use ($data, $articleId, $visitorHash, $articleVersionId, $deduplicationKey): KnowledgeBaseArticleFeedback {
                $feedback = KnowledgeBaseArticleFeedback::query()
                    ->where('deduplication_key', $deduplicationKey)
                    ->lockForUpdate()
                    ->first();

                if (! $feedback instanceof KnowledgeBaseArticleFeedback) {
                    $saturated = $this->addressFeedbackAtCapacity($articleId, $articleVersionId, $visitorHash);

                    if ($saturated instanceof KnowledgeBaseArticleFeedback) {
                        return $saturated;
                    }

                    $feedback = new KnowledgeBaseArticleFeedback;
                }

                return $this->storeFeedback($feedback, $data, $articleId, $visitorHash, $articleVersionId, $deduplicationKey);
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            $feedback = KnowledgeBaseArticleFeedback::query()
                ->where('deduplication_key', $deduplicationKey)
                ->first();

            if (! $feedback instanceof KnowledgeBaseArticleFeedback) {
                throw $uniqueConstraintViolationException;
            }

            return DB::transaction(
                fn (): KnowledgeBaseArticleFeedback => $this->storeFeedback(
                    KnowledgeBaseArticleFeedback::query()
                        ->whereKey($feedback->getKey())
                        ->lockForUpdate()
                        ->firstOrFail(),
                    $data,
                    $articleId,
                    $visitorHash,
                    $articleVersionId,
                    $deduplicationKey,
                ),
                attempts: 5,
            );
        }
    }

    /**
     * Returns the latest feedback from this address when it already holds the configured number
     * of distinct visitors for the article version, so a new identity cannot add another vote.
     */
    private function addressFeedbackAtCapacity(int $articleId, ?int $articleVersionId, ?string $visitorHash): ?KnowledgeBaseArticleFeedback
    {
        if ($visitorHash === null) {
            return null;
        }

        $configured = config('capell-knowledge-base.feedback.max_visitors_per_address', 25);
        $capacity = is_numeric($configured) ? max(1, (int) $configured) : 25;

        $query = KnowledgeBaseArticleFeedback::query()
            ->where('article_id', $articleId)
            ->where('visitor_hash', $visitorHash)
            ->when(
                $articleVersionId === null,
                fn ($query) => $query->whereNull('article_version_id'),
                fn ($query) => $query->where('article_version_id', $articleVersionId),
            );

        if ($query->clone()->count() < $capacity) {
            return null;
        }

        return $query->latest('submitted_at')->latest('id')->first();
    }

    private function storeFeedback(
        KnowledgeBaseArticleFeedback $feedback,
        RecordKnowledgeBaseArticleFeedbackData $data,
        int $articleId,
        ?string $visitorHash,
        ?int $articleVersionId,
        ?string $deduplicationKey,
    ): KnowledgeBaseArticleFeedback {
        $feedback->fill([
            'article_id' => $articleId,
            'article_version_id' => $articleVersionId,
            'helpful' => $data->helpful,
            'comment' => $data->comment === null ? null : trim($data->comment),
            'visitor_hash' => $visitorHash,
            'user_agent_hash' => KnowledgeBaseArticleFeedbackIdentity::nullableHash($data->userAgent),
            'submitted_at' => now(),
            'deduplication_key' => $deduplicationKey,
        ]);

        if (! $feedback->exists || $feedback->isDirty(['helpful', 'comment'])) {
            $feedback->forceFill([
                'moderation_status' => KnowledgeBaseFeedbackModerationStatus::Pending,
                'moderated_at' => null,
            ]);
        }

        $feedback->save();

        return $feedback;
    }

    private function integerModelKey(mixed $key): int
    {
        if (is_int($key) || (is_string($key) && ctype_digit($key))) {
            return (int) $key;
        }

        throw new LogicException('Knowledge base feedback requires an integer model key.');
    }

    private function nullableIntegerModelKey(mixed $key): ?int
    {
        return $key === null ? null : $this->integerModelKey($key);
    }
}

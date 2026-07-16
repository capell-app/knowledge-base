<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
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
        $visitorHash = $this->hashNullable($data->visitorIdentifier);
        $articleVersionId = $this->nullableIntegerModelKey(
            $data->articleVersion?->getKey() ?? $data->article->current_version_id,
        );
        $deduplicationKey = $visitorHash === null
            ? null
            : $this->deduplicationKey($articleId, $articleVersionId, $visitorHash);

        if ($deduplicationKey === null) {
            return $this->storeFeedback(new KnowledgeBaseArticleFeedback, $data, $articleId, $visitorHash, $articleVersionId, null);
        }

        try {
            return DB::transaction(function () use ($data, $articleId, $visitorHash, $articleVersionId, $deduplicationKey): KnowledgeBaseArticleFeedback {
                $feedback = KnowledgeBaseArticleFeedback::query()
                    ->where('deduplication_key', $deduplicationKey)
                    ->lockForUpdate()
                    ->first() ?? new KnowledgeBaseArticleFeedback;

                return $this->storeFeedback($feedback, $data, $articleId, $visitorHash, $articleVersionId, $deduplicationKey);
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $exception) {
            $feedback = KnowledgeBaseArticleFeedback::query()
                ->where('deduplication_key', $deduplicationKey)
                ->first();

            if (! $feedback instanceof KnowledgeBaseArticleFeedback) {
                throw $exception;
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
            'user_agent_hash' => $this->hashNullable($data->userAgent),
            'submitted_at' => now(),
            'deduplication_key' => $deduplicationKey,
        ]);

        $feedback->save();

        return $feedback;
    }

    private function deduplicationKey(int $articleId, ?int $articleVersionId, string $visitorHash): string
    {
        return hash('sha256', implode(':', [
            (string) $articleId,
            $articleVersionId === null ? 'none' : (string) $articleVersionId,
            $visitorHash,
        ]));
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

    private function hashNullable(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash('sha256', trim($value) . '|' . config('capell-knowledge-base.feedback.hash_salt'));
    }
}

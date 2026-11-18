<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support;

use LogicException;

final class KnowledgeBaseArticleFeedbackIdentity
{
    public const string VISITOR_COOKIE = 'capell_kb_feedback_visitor';

    public static function visitorHash(?string $visitorIdentifier): ?string
    {
        return self::nullableHash($visitorIdentifier);
    }

    public static function nullableHash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $salt = config('capell-knowledge-base.feedback.hash_salt');

        if (! is_string($salt)) {
            throw new LogicException('Knowledge base feedback hashing requires a string salt.');
        }

        return hash('sha256', trim($value) . '|' . $salt);
    }

    public static function isValidVisitorToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1;
    }

    public static function deduplicationKey(int $articleId, ?int $articleVersionId, string $visitorHash): string
    {
        return hash('sha256', implode(':', [
            (string) $articleId,
            $articleVersionId === null ? 'none' : (string) $articleVersionId,
            $visitorHash,
        ]));
    }
}

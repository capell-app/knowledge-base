<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Policies;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Override;

/** Versions are immutable evidence; viewing follows the article operator gate. */
final class KnowledgeBaseArticleVersionPolicy extends AbstractKnowledgeBaseResourcePolicy
{
    #[Override]
    public function create(User $user): bool
    {
        return false;
    }

    #[Override]
    public function update(User $user, Model $record): bool
    {
        return false;
    }

    #[Override]
    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    #[Override]
    public function deleteAny(User $user): bool
    {
        return false;
    }

    #[Override]
    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    #[Override]
    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Policies;

use Capell\Admin\Support\SiteScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;

abstract class AbstractKnowledgeBaseResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function create(User $user): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->isGlobalKnowledgeBaseOperator($user);
    }

    private function isGlobalKnowledgeBaseOperator(User $user): bool
    {
        return SiteScope::isGlobalActor($user);
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support;

use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** A slug or key belongs to one record. One in the bin keeps its own, so that it can come back with it. */
final class TakenName
{
    /**
     * @param  Builder<KnowledgeBaseArticle>|Builder<KnowledgeBaseCollection>  $holders  whoever has the name, the bin included
     * @param  string  $message  what to say when the holder is in the list
     *
     * @throws ValidationException
     */
    public static function refuse(Builder $holders, string $field, string $message): void
    {
        $holder = $holders->first();

        if ($holder !== null) {
            throw ValidationException::withMessages([
                $field => __('capell-knowledge-base::generic.validation.' . ($holder->trashed() ? 'taken_in_bin' : $message)),
            ]);
        }
    }
}

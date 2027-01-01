<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Deletes a collection that holds nothing any more. The database deletes the articles of a collection with it, so one
 * that still has articles or collections, in the bin too, stays.
 *
 * @method static bool run(KnowledgeBaseCollection $collection, bool $forGood = false)
 */
final class DeleteKnowledgeBaseCollectionAction
{
    use AsFake;
    use AsObject;

    public function handle(KnowledgeBaseCollection $collection, bool $forGood = false): bool
    {
        return DB::transaction(static function () use ($collection, $forGood): bool {
            $stored = KnowledgeBaseCollection::withTrashed()->whereKey($collection->getKey())->lockForUpdate()->first();

            if (! $stored instanceof KnowledgeBaseCollection
                || $stored->articles()->withTrashed()->exists()
                || $stored->children()->withTrashed()->exists()) {
                return false;
            }

            return (bool) ($forGood ? $stored->forceDelete() : $stored->delete());
        });
    }
}

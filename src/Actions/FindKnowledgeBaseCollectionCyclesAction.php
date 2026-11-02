<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Collections whose parent chain never reaches the root. Public navigation
 * starts at the root, so these branches are unreachable from the index.
 *
 * @method static list<int> run()
 */
final class FindKnowledgeBaseCollectionCyclesAction
{
    use AsFake;
    use AsObject;

    /**
     * @return list<int>
     */
    public function handle(): array
    {
        $parents = [];

        foreach (KnowledgeBaseCollection::query()->pluck('parent_id', 'id') as $id => $parentId) {
            $parents[(int) $id] = is_numeric($parentId) ? (int) $parentId : null;
        }

        $detached = [];

        foreach (array_keys($parents) as $id) {
            $seen = [];
            $current = $id;

            while (! isset($seen[$current])) {
                $seen[$current] = true;
                $next = $parents[$current] ?? null;

                if ($next === null || ! array_key_exists($next, $parents)) {
                    continue 2;
                }

                $current = $next;
            }

            $detached[] = $id;
        }

        return $detached;
    }
}

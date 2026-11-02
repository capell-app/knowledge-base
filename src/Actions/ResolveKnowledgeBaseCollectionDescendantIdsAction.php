<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Every collection nested under the given one, at any depth. Each collection
 * is visited once, so an existing malformed loop cannot recurse forever.
 *
 * @method static list<int> run(KnowledgeBaseCollection $collection)
 */
final class ResolveKnowledgeBaseCollectionDescendantIdsAction
{
    use AsFake;
    use AsObject;

    /**
     * @return list<int>
     */
    public function handle(KnowledgeBaseCollection $collection): array
    {
        $childrenByParent = [];

        foreach (KnowledgeBaseCollection::query()->whereNotNull('parent_id')->pluck('parent_id', 'id') as $id => $parentId) {
            if (is_numeric($parentId)) {
                $childrenByParent[(int) $parentId][] = (int) $id;
            }
        }

        $key = $collection->getKey();

        if (! is_numeric($key)) {
            return [];
        }

        $root = (int) $key;
        $seen = [$root => true];
        $queue = [$root];
        $descendants = [];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($childrenByParent[$current] ?? [] as $child) {
                if (isset($seen[$child])) {
                    continue;
                }

                $seen[$child] = true;
                $descendants[] = $child;
                $queue[] = $child;
            }
        }

        return $descendants;
    }
}

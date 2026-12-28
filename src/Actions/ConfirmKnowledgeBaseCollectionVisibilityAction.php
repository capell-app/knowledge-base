<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Records that somebody looked at a public collection and means it to be public. The visibility itself stays as it is.
 *
 * @method static bool run(KnowledgeBaseCollection $collection, Authenticatable $actor)
 */
final class ConfirmKnowledgeBaseCollectionVisibilityAction
{
    use AsFake;
    use AsObject;

    /** @return bool false when it is private or confirmed meanwhile */
    public function handle(KnowledgeBaseCollection $collection, Authenticatable $actor): bool
    {
        Gate::forUser($actor)->authorize('update', $collection);

        return KnowledgeBaseCollection::query()
            ->whereKey($collection->getKey())
            ->unconfirmedPublic()
            ->toBase()
            ->update(['visibility_confirmed_at' => now()]) === 1;
    }
}

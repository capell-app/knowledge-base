<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Models\KnowledgeBaseArticleVersion;
use Capell\KnowledgeBase\Models\KnowledgeBaseRelatedArticle;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticlePolicy;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticleVersionPolicy;
use Capell\KnowledgeBase\Tests\Fixtures\Models\KnowledgeBasePolicyTestUser;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;
use Illuminate\Support\Facades\Gate;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('resolves knowledge base relation models through the existing global operator policy', function (string $model, string $policy): void {
    $record = new $model;
    $scoped = new KnowledgeBasePolicyTestUser(assignedSiteIds: [1], permissions: ['ViewAny:KnowledgeBaseArticle']);
    $global = new KnowledgeBasePolicyTestUser(global: true);

    assert(class_exists($policy));
    expect(Gate::getPolicyFor($model))->toBeInstanceOf($policy)
        ->and(Gate::forUser($scoped)->allows('viewAny', $model))->toBeFalse()
        ->and(Gate::forUser($scoped)->allows('view', $record))->toBeFalse()
        ->and(Gate::forUser($global)->allows('viewAny', $model))->toBeTrue()
        ->and(Gate::forUser($global)->allows('view', $record))->toBeTrue();
})->with([
    [KnowledgeBaseArticleVersion::class, KnowledgeBaseArticleVersionPolicy::class],
    [KnowledgeBaseRelatedArticle::class, KnowledgeBaseArticlePolicy::class],
]);

it('keeps article versions immutable even for a global operator', function (): void {
    $policy = new KnowledgeBaseArticleVersionPolicy;
    $user = new KnowledgeBasePolicyTestUser(global: true);
    $record = new KnowledgeBaseArticleVersion;

    expect($policy->create($user))->toBeFalse()
        ->and($policy->update($user, $record))->toBeFalse()
        ->and($policy->delete($user, $record))->toBeFalse()
        ->and($policy->deleteAny($user))->toBeFalse()
        ->and($policy->forceDelete($user, $record))->toBeFalse()
        ->and($policy->forceDeleteAny($user))->toBeFalse();
});

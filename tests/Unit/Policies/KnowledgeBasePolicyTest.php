<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseCollection;
use Capell\KnowledgeBase\Policies\KnowledgeBaseArticlePolicy;
use Capell\KnowledgeBase\Policies\KnowledgeBaseCollectionPolicy;
use Capell\KnowledgeBase\Tests\Fixtures\Models\KnowledgeBasePolicyTestUser;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

it('denies knowledge base resources to users without shield permissions', function (string $policyClass, string $recordClass): void {
    $policy = new $policyClass;
    $record = new $recordClass;
    $user = new KnowledgeBasePolicyTestUser;

    expect(knowledgeBasePolicyCall($policy, 'viewAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'create', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'deleteAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'view', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'update', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'delete', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'restore', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'restoreAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'forceDelete', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'forceDeleteAny', $user))->toBeFalse();
})->with([
    'collections' => [KnowledgeBaseCollectionPolicy::class, KnowledgeBaseCollection::class],
    'articles' => [KnowledgeBaseArticlePolicy::class, KnowledgeBaseArticle::class],
]);

it('denies site-scoped actors even when they hold every historical knowledge base permission', function (string $policyClass, string $recordClass, string $subject): void {
    $policy = new $policyClass;
    $record = new $recordClass;
    $user = new KnowledgeBasePolicyTestUser(permissions: [
        knowledgeBasePolicyPermission('view_any', $subject),
        knowledgeBasePolicyPermission('create', $subject),
        knowledgeBasePolicyPermission('update', $subject),
        knowledgeBasePolicyPermission('delete', $subject),
        knowledgeBasePolicyPermission('delete_any', $subject),
    ]);

    expect(knowledgeBasePolicyCall($policy, 'viewAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'create', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'deleteAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'view', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'update', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'delete', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'restore', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'restoreAny', $user))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'forceDelete', $user, $record))->toBeFalse()
        ->and(knowledgeBasePolicyCall($policy, 'forceDeleteAny', $user))->toBeFalse();
})->with([
    'collections' => [KnowledgeBaseCollectionPolicy::class, KnowledgeBaseCollection::class, 'KnowledgeBaseCollection'],
    'articles' => [KnowledgeBaseArticlePolicy::class, KnowledgeBaseArticle::class, 'KnowledgeBaseArticle'],
]);

it('allows global admins to use knowledge base resource policies', function (string $policyClass, string $recordClass): void {
    $policy = new $policyClass;
    $record = new $recordClass;
    $user = new KnowledgeBasePolicyTestUser(global: true);

    expect(knowledgeBasePolicyCall($policy, 'viewAny', $user))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'create', $user))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'deleteAny', $user))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'view', $user, $record))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'update', $user, $record))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'delete', $user, $record))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'restore', $user, $record))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'restoreAny', $user))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'forceDelete', $user, $record))->toBeTrue()
        ->and(knowledgeBasePolicyCall($policy, 'forceDeleteAny', $user))->toBeTrue();
})->with([
    'collections' => [KnowledgeBaseCollectionPolicy::class, KnowledgeBaseCollection::class],
    'articles' => [KnowledgeBaseArticlePolicy::class, KnowledgeBaseArticle::class],
]);

it('scopes both knowledge base resource queries away from site-scoped actors', function (): void {
    auth()->setUser(new KnowledgeBasePolicyTestUser(assignedSiteIds: [10]));

    expect(KnowledgeBaseArticleResource::getEloquentQuery()->toSql())->toContain('1 = 0')
        ->and(KnowledgeBaseCollectionResource::getEloquentQuery()->toSql())->toContain('1 = 0');
});

function knowledgeBasePolicyCall(object $policy, string $method, mixed ...$arguments): bool
{
    $result = $policy->{$method}(...$arguments);

    expect($result)->toBeBool();
    throw_unless(is_bool($result), RuntimeException::class, 'Expected policy call to return a boolean.');

    return $result;
}

function knowledgeBasePolicyPermission(string $ability, string $subject): string
{
    return $ability . ':' . $subject;
}

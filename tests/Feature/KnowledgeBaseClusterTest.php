<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\KnowledgeBase\Filament\Clusters\KnowledgeBaseCluster;
use Capell\KnowledgeBase\Filament\Resources\Articles\KnowledgeBaseArticleResource;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

uses(KnowledgeBaseTestCase::class);

it('shows knowledge base as one Website sidebar item with its screens inside the cluster', function (): void {
    // Catches: a screen dropping out of the cluster and coming back as its own sidebar item.
    expect(KnowledgeBaseCluster::getNavigationGroup())->toBe(NavigationGroupEnum::Website)
        ->and(KnowledgeBaseCluster::getNavigationLabel())->toBe('Knowledge base')
        ->and(KnowledgeBaseCluster::getClusterBreadcrumb())->toBe('Knowledge base')
        ->and(KnowledgeBaseArticleResource::getCluster())->toBe(KnowledgeBaseCluster::class)
        ->and(KnowledgeBaseCollectionResource::getCluster())->toBe(KnowledgeBaseCluster::class)
        ->and(KnowledgeBaseArticleResource::getNavigationGroup())->toBeNull()
        ->and(KnowledgeBaseCollectionResource::getNavigationGroup())->toBeNull();
});

it('keeps the clustered knowledge base screens at their existing admin addresses', function (): void {
    // The cluster adds its own slug in front, so screen slugs leave the package prefix out.
    expect(KnowledgeBaseCluster::getSlug() . '/' . KnowledgeBaseArticleResource::getSlug())->toBe('knowledge-base/articles/knowledge-base-articles')
        ->and(KnowledgeBaseCluster::getSlug() . '/' . KnowledgeBaseCollectionResource::getSlug())->toBe('knowledge-base/collections/knowledge-base-collections');
});

<?php

declare(strict_types=1);

use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseArticleFeedbackSummaryAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\CreateKnowledgeBaseCollectionAction;
use Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseArticleData;
use Capell\KnowledgeBase\Data\CreateKnowledgeBaseCollectionData;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Enums\KnowledgeBaseArticleStatus;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticle;
use Capell\KnowledgeBase\Models\KnowledgeBaseArticleFeedback;
use Capell\KnowledgeBase\Tests\KnowledgeBaseTestCase;

require_once dirname(__DIR__, 2) . '/KnowledgeBaseTestCase.php';

uses(KnowledgeBaseTestCase::class);

function feedbackVisitorArticle(): KnowledgeBaseArticle
{
    $collection = CreateKnowledgeBaseCollectionAction::run(new CreateKnowledgeBaseCollectionData(title: 'Troubleshooting'));

    return CreateKnowledgeBaseArticleAction::run(new CreateKnowledgeBaseArticleData(
        collection: $collection,
        title: 'Fix Cache',
        body: '<p>Clear cache safely.</p>',
        status: KnowledgeBaseArticleStatus::Published,
    ));
}

function recordVisitorFeedback(KnowledgeBaseArticle $article, string $token, string $comment, string $address = '192.0.2.10', bool $helpful = true): KnowledgeBaseArticleFeedback
{
    return RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
        article: $article,
        helpful: $helpful,
        comment: $comment,
        visitorIdentifier: $address,
        userAgent: 'Example Browser',
        visitorToken: $token,
    ));
}

it('keeps the feedback of different visitors who share one network address', function (): void {
    $article = feedbackVisitorArticle();

    recordVisitorFeedback($article, str_repeat('a', 40), 'First colleague');
    recordVisitorFeedback($article, str_repeat('b', 40), 'Second colleague');

    expect(KnowledgeBaseArticleFeedback::query()->orderBy('id')->pluck('comment')->all())
        ->toBe(['First colleague', 'Second colleague']);
});

it('updates the same visitor\'s feedback instead of adding a second vote', function (): void {
    $article = feedbackVisitorArticle();

    recordVisitorFeedback($article, str_repeat('a', 40), 'Before');
    expect(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->helpfulFeedbackCount)->toBe(1);
    recordVisitorFeedback($article, str_repeat('a', 40), 'After', '198.51.100.7', helpful: false);

    expect(KnowledgeBaseArticleFeedback::query()->pluck('comment')->all())->toBe(['After'])
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->feedbackCount)->toBe(1)
        ->and(BuildKnowledgeBaseArticleFeedbackSummaryAction::run($article)->helpfulFeedbackCount)->toBe(0);
});

it('stops new identities from one address adding votes beyond the configured cap', function (): void {
    config(['capell-knowledge-base.feedback.max_visitors_per_address' => 2]);
    $article = feedbackVisitorArticle();

    recordVisitorFeedback($article, str_repeat('a', 40), 'One');
    recordVisitorFeedback($article, str_repeat('b', 40), 'Two');
    recordVisitorFeedback($article, str_repeat('c', 40), 'Three');
    recordVisitorFeedback($article, str_repeat('d', 40), 'Other network', '198.51.100.7');

    expect(KnowledgeBaseArticleFeedback::query()->orderBy('id')->pluck('comment')->all())
        ->toBe(['One', 'Two', 'Other network']);
});

it('issues a visitor cookie with feedback and reuses it on the next submission', function (): void {
    $article = feedbackVisitorArticle()->load('collection');
    $url = route('capell-knowledge-base.article.feedback', [
        'collectionSlug' => $article->collection->slug,
        'articleSlug' => $article->slug,
    ]);

    $first = $this->post($url, ['helpful' => '1', 'comment' => 'First']);
    $first->assertRedirect()->assertCookie('capell_kb_feedback_visitor');

    $token = $first->getCookie('capell_kb_feedback_visitor')?->getValue();

    $this->withCookie('capell_kb_feedback_visitor', (string) $token)
        ->post($url, ['helpful' => '0', 'comment' => 'Second']);

    expect(KnowledgeBaseArticleFeedback::query()->pluck('comment')->all())->toBe(['Second']);
});

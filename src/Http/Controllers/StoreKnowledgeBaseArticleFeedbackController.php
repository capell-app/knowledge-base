<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Http\Controllers;

use Capell\KnowledgeBase\Actions\BuildPublicKnowledgeBaseArticleDataAction;
use Capell\KnowledgeBase\Actions\FindPublicKnowledgeBaseArticleAction;
use Capell\KnowledgeBase\Actions\RecordKnowledgeBaseArticleFeedbackAction;
use Capell\KnowledgeBase\Data\RecordKnowledgeBaseArticleFeedbackData;
use Capell\KnowledgeBase\Support\KnowledgeBaseArticleFeedbackIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class StoreKnowledgeBaseArticleFeedbackController
{
    public function __invoke(Request $request, string $collectionSlug, string $articleSlug): RedirectResponse
    {
        $article = FindPublicKnowledgeBaseArticleAction::run($collectionSlug, $articleSlug);

        abort_if($article === null, 404);
        abort_if(BuildPublicKnowledgeBaseArticleDataAction::run($article) === null, 404);

        $validated = $request->validate([
            'helpful' => ['required', Rule::in(['0', '1', 0, 1, true, false])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $cookieToken = $request->cookie(KnowledgeBaseArticleFeedbackIdentity::VISITOR_COOKIE);
        $visitorToken = is_string($cookieToken) && KnowledgeBaseArticleFeedbackIdentity::isValidVisitorToken($cookieToken) ? $cookieToken : Str::random(40);

        RecordKnowledgeBaseArticleFeedbackAction::run(new RecordKnowledgeBaseArticleFeedbackData(
            article: $article,
            helpful: (bool) (int) $validated['helpful'],
            articleVersion: $article->currentVersion,
            comment: is_string($validated['comment'] ?? null) ? $validated['comment'] : null,
            visitorIdentifier: $request->ip(),
            userAgent: $request->userAgent(),
            visitorToken: $visitorToken,
        ));

        // The fragment shows the thank-you note. A session flash would put per-visitor text in a page shared caches keep.
        return redirect()
            ->to(route('capell-knowledge-base.article', [
                'collectionSlug' => $collectionSlug,
                'articleSlug' => $articleSlug,
            ]) . '#knowledge-base-feedback-sent')
            ->withCookie(cookie(
                name: KnowledgeBaseArticleFeedbackIdentity::VISITOR_COOKIE,
                value: $visitorToken,
                minutes: 60 * 24 * 365,
                path: '/',
                secure: $request->isSecure(),
                httpOnly: true,
                sameSite: 'lax',
            ));
    }
}

# Knowledge Base

<!-- prettier-ignore-start -->

A help centre at its own /docs address holds your answers to the questions customers keep asking, grouped into collections that visitors browse. Every site on the install shows the same help centre. Each article ends with a Helpful or Not helpful button and a box for a comment.

Only Super Admins can write articles, not editors limited to one site. In the admin they write an article in the same text editor as pages, or as HTML, choose a collection and set its status to Published. Until then it stays a draft and visitors get a not found page. Collections can sit inside other collections, and you put them in the order you want. Every save keeps the earlier wording. Related articles can be shown below each article.

Published articles also go into a plain text list at /docs/llms.txt for AI assistants, and you can leave an article out of it. After someone has voted, the article shows the share who found it helpful. Each article's Feedback tab shows the comments, and a vote you reject stops counting towards its totals. Your article list has a column for the helpful rate.

## What it does for you

Knowledge Base publishes portfolio-wide help articles that visitors can browse and search. It is managed by global administrators, not by site-scoped editors. Build the collection structure first, then create articles within it.

This access boundary is based on whether the account is a global actor. The package does not define separate article or collection permission grants, and giving historical Knowledge Base permissions to a site-scoped account does not reveal the resources.

## Create collections

Go to **Knowledge base → Collections**. Give each collection a title, slug, optional key and description, then set its parent and sort order when it belongs in a hierarchy. Use **Visibility** to decide whether the collection is public.

Articles in a private collection are not included in public knowledge-base navigation, search documents, or AI-readable output even if those articles are published.

Collection visibility does not inherit through the hierarchy. Check every child collection explicitly. A public child beneath a private parent is omitted from the navigation tree because its parent is absent, but its articles can still appear through their direct URLs, search documents, and AI-readable output.

## Create and publish articles

Open **Articles** and select a collection. Add the title, optional slug and summary, required body, version label, and AI-readable setting. New articles default to **Draft**; choose **Published** when the current article version should be publicly available, or **Archived** to remove it from public output.

Public visibility requires all of the following:

- the article is **Published**;
- it has a current version and publication date; and
- its collection is public.

Open **Address, version and AI** and turn off **AI assistants may read this article** when a public article should not be included in the package's AI-readable knowledge output.

Every article save creates a new version and makes it the current version; the edit form proposes the next `vN` label. Saving with **Published** publishes that version immediately. Saving a currently published article as **Draft** or **Archived** removes the whole article from current public output rather than keeping the previous published version live. The older version remains in history, but the resource has no restore or republish action for it.

Article text is stored as HTML. Dangerous elements and event handlers are stripped at the public render boundary, not removed from the stored version. Do not put secrets in draft, archived, or private content merely because visitors cannot route to it.

Changing a collection or article slug changes its public URL. Knowledge Base does not create a redirect for the old path, so arrange one separately before changing a live slug. A change shows at the next visit: browsers and shared caches ask the site each time before they use a copy again.

## Delete articles and collections

**Delete** is in the row menu of both lists and at the top of an open article or collection. What you delete goes to the bin and leaves the public site at once. An article keeps its versions, feedback and related links there.

To bring something back, set the filter **Deleted records** above the list and choose **Restore** in the row menu. An article comes back with the status and address it had. **Force delete** in the same menu removes it for good.

A collection can only be deleted when it is empty. Articles and collections in the bin count too. A slug or key stays taken while its record is in the bin.

## Review article history and related help

Saving an article creates a version. The **Versions** relation shows the version label, title, current-version marker, and publication/creation dates; it is an audit view rather than an editor for old versions.

Use **Related articles** to link another article, select a relation type, and set its order. Related links are shown only when the related article also meets the public-visibility rules.

Relations are directional: linking B from A does not link A from B. The current public template uses the sort order but presents every relation type under the same **Related articles** heading.

## Public routes and AI-readable output

The package exposes its index at `/docs`, articles below `/docs/{collection}/{article}`, and a public plain-text AI feed at `/docs/llms.txt` by default. An integrator can change the prefix or disable all package routes. That switch affects the public AI feed only; it does not make an otherwise published article private or remove it from normal search documents.

The package ships a basic public view, but it does not add links to the site's main navigation. Configure theme navigation and any wider search presentation separately.

## Seed the demo

The demo command accepts **Sites** and **Languages** options for compatibility with portable Capell demo runners. Knowledge Base content is portfolio-wide and its records are not site- or language-scoped, so those options are deliberate no-ops: they do not filter or duplicate the seeded collections, articles, relations, or feedback. Use **Force** when a repeat run should restore the shipped semantic content; repeat runs keep the existing records and counts stable.

## Feedback, privacy, and retention

- The public feedback endpoint accepts helpful/not-helpful votes and an optional comment of up to 2,000 characters. It is CSRF-exempt and rate-limited to 30 requests per minute by default, with per-comment review available on the article’s **Feedback** tab.
- Visitor IP addresses and user agents are stored as salted SHA-256 hashes rather than raw values. Comments, votes, article bodies, and versions are not encrypted by this package.
- A repeat vote with the same visitor token for the same article version updates the existing row and comment, even if the visitor's IP changes. Different browser tokens keep separate votes on a shared IP, up to the configured address cap (25 per article version by default). Requests without a valid token fall back to the IP hash; requests with neither identity are not deduplicated.
- Open an article’s **Feedback** tab to read comments, filter by review status, and approve or reject individual entries. Only operators authorised to update the article can review its feedback. Comments remain private. New and existing feedback starts **Pending review** and its vote counts immediately; rejecting it removes the vote from public and admin totals, and approving it restores the vote. A changed vote or comment returns to pending review; submitting identical feedback preserves the review.
- `capell:knowledge-base:prune` permanently deletes feedback older than 365 days by default. It also deletes versions older than that cutoff beyond the newest 20 per article, never deletes the current version, and processes at most 500 surplus versions per article on one run.
- The manifest declares that command as a daily job, but the package does not currently register it with Laravel's scheduler. Add the command to the host schedule and keep Laravel's scheduler running; large version histories may need repeated runs.

## Good to know

- Article slugs must be unique within a collection. Collection slugs and keys are unique across the knowledge base.
- The public article body is sanitised, and public payloads omit authoring identifiers and raw visitor details.

---

For how to use Knowledge Base, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->

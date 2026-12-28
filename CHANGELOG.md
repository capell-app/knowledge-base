# Changelog

All notable changes to `capell-app/knowledge-base` will be documented in this file.

## Unreleased

- What the knowledge base answers at its own addresses is in the language of the site. Before, it was in the language of the installation.
- A collection made or saved as **Private** is private. Before, choosing **Private** stored it as public. **Check your collections after you update**: one you meant to be private may be public. **Site Health** names each public collection, as a warning, until you choose **It is meant to be public** on the **Collections** list or save the collection. It changes no visibility itself. A collection also opens with its visibility chosen, where it was empty.
- A collection or article that is made, changed, hidden or deleted asks Site Discovery for a new sitemap. Before, a sitemap kept the addresses of a collection made private until something else renewed it.
- An article has one address. Another spelling of it, such as a capital letter on MySQL, is sent there with a permanent redirect.
- The public contents page and `/docs/llms.txt` leave out articles that a visitor without access may not open.
- An article's vote totals no longer fail on the second view within five minutes under Laravel's default cache setting (`cache.serializable_classes` set to `false`).
- Article pages no longer carry the visitor's form token or feedback message, so a shared cache can keep one copy for everyone. The feedback form already posts to a route that needs no token. After sending feedback the visitor returns to the article's thank-you note by its `#knowledge-base-feedback-sent` link instead of a one-time session message. Before, every article held the visitor's session token in a response that shared caches were allowed to keep.
- A Knowledge Base page on a host whose site cannot be loaded, such as a site with no translation for the domain's language, now renders its standalone page and reports the fault. It used to fail the request with a server error.
- Public routes now revalidate on every request through the shared public-read projection headers instead of a five-minute shared-cache lifetime, so restricted content cannot persist in shared caches.
- Added `capell:knowledge-base-demo` to seed public collections, articles, a related link, and sample feedback for demos and screenshot fixtures.
- Registered Knowledge Base as an optional Capell Search source with public-safe article search payloads.
- Registered published Knowledge Base articles as optional Site Discovery public URLs and added public-safe Article schema data output.
- Added `/docs/llms.txt` AI-readable public output.
- Added Article edit related-article management and feedback aggregate displays.
- Corrected cache-safety metadata to the current global, single-locale content scope.
- Added configurable throttle middleware to the anonymous article feedback endpoint.
- Repeat feedback from the same visitor for the same article version now updates the existing feedback row instead of creating duplicate votes.
- Updated package README text to describe the shipped admin resources, public `/docs` routes, and feedback safety behavior.

### 2026-06-03

- Fixed a stored-XSS risk in public article rendering: the article body is emitted via Blade `{!! !!}` in `resources/views/article.blade.php`, but the author-authored HTML was previously rendered raw. Article HTML is now sanitised at the public render-data boundary in `BuildPublicKnowledgeBaseArticleDataAction` via the new `SanitizeKnowledgeBaseArticleHtmlAction`, which strips `<script>`, `<iframe>`, and inline event handlers while preserving safe rich-text markup (headings, lists, links, images, tables, code).
- Implemented real `KnowledgeBaseHealthCheck` diagnostics: the previously stubbed critical check now asserts that the Knowledge Base storage tables exist, the Eloquent models are discoverable, and the public output Actions (navigation, article, AI-readable) are autoloadable. Added `runDiagnostics()` and `passed()` following the shared Capell health-check convention.
- Rewrote the marketplace summary and package descriptions (`capell.json` and `composer.json`) to describe shipped behaviour (public doc collections, reader feedback, a theme-agnostic `/docs` site, typed public and AI-readable payloads) rather than overclaiming version-UI and full-text search that are not yet reachable through any shipped surface.
- Added `symfony/html-sanitizer` to the package dependencies to back the public article HTML sanitiser.
- Added test coverage for the article HTML sanitisation and the health-check diagnostics (pass and fail).

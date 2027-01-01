# Changelog

All notable changes to `capell-app/knowledge-base` will be documented in this file.

## Unreleased

- What you type on the screens for help articles and collections is kept for you until you save. Come back after a closed tab and you are asked whether to continue. Needs Capell Admin 1.0.101.
- With the page cache on, an article published, moved or made public at an address somebody had already visited is shown at once. Before, it kept answering "Page not found".
- When you change the address of a published article, move it to another collection or change a collection's address, the old addresses now lead to the new one. Before, they answered "Page not found". An address that another article takes belongs to that article. Drafts and private collections keep none. Run the new migration.
- An article is written in the same text editor as pages, across the full width under the title, and its text is no longer shown as code. An article that is opened and only saved keeps its text exactly as it was. Where a change in the editor would cost formatting it cannot keep, such as jump marks, the text is held: **Edit as HTML** changes it and keeps the formatting, and **Edit here without it** asks once and opens it for typing.
- Saving an article is at the top right, and at the bottom on a phone, so it no longer covers the text. Slug, version and whether AI assistants may read the article are in the closed section **Address, version and AI**, which opens when something in it is refused.
- An article can be saved again and again on the same screen, and each save is kept. The form takes the next version label after each one.
- When two people have the same article or collection open, the second save keeps what the first one changed. If both changed the same field, the form says who saved it and when, and asks whose version is right. Needs the Admin release that keeps newer saves.
- Articles and empty collections can be deleted, from the lists and from the open record. They go to the bin, leave the public site at once, and come back with their address through the filter **Deleted records**. Run the new migration.
- An earlier version of an article can be read under **Versions**, with **Read this version**, and its HTML can be copied from there.
- A link to a related article can be removed.
- Site search finds an article by the first 1,000 characters of its text too, not only by its title.
- The summary of an article is its description in search engines.
- The sitemap and the site search name each article on every site and in every language that shows it, with an address that leads there.
- **Search weight** is gone from articles. It changed nothing in the order of the results.
- A collection with an address or a key that another one has is refused with a message beside the field.
- Old feedback and search records are cleared every day as the settings say. `capell:knowledge-base:prune` was never scheduled.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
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

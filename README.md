# Knowledge Base

<!-- prettier-ignore-start -->

A help centre at its own /docs address holds your answers to the questions customers keep asking, grouped into collections that visitors browse. Every site on the install shows the same help centre. Each article ends with a Helpful or Not helpful button and a box for a comment.

Only Super Admins can write articles, not editors limited to one site. In the admin they write an article in a plain box that accepts HTML, choose a collection and set its status to Published. Until then it stays a draft and visitors get a not found page. Collections can sit inside other collections, and you put them in the order you want. Every save keeps the earlier wording. Related articles can be shown below each article.

Published articles also go into a plain text list at /docs/llms.txt for AI assistants, and you can leave an article out of it. After someone has voted, the article shows the share who found it helpful. Each article's Feedback tab shows the comments, and a vote you reject stops counting towards its totals. Your article list has a column for the helpful rate.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/knowledge-base).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/knowledge-base).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.83`, `capell-app/core ^1.0.79`, `capell-app/discovery-foundation ^1.0`, `capell-app/frontend ^1.0.79`, `filament/filament ^5.12.1`, `filament/support ^5.12.1`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/knowledge-base`.

## Quick Start

1. Install the package: `composer require capell-app/knowledge-base`.
2. See it working: run `php artisan capell:knowledge-base-demo`.
3. Open the package admin surface at `/admin/knowledge-base/articles/knowledge-base-articles` and confirm Knowledge Base is available.

## For Developers

Actions build sanitized public article data, navigation, search documents, and AI-readable output from the same article records.

## Configure

- **Configuration files:** `config/capell-knowledge-base.php`.
- **Commands:** `php artisan capell:knowledge-base-demo`, `php artisan capell:knowledge-base:prune`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.83`, `capell-app/core ^1.0.79`, `capell-app/discovery-foundation ^1.0`, `capell-app/frontend ^1.0.79`.
- Run migrations before opening package resources or public routes.
- Review middleware, throttling, signatures, and public-output safety in `routes/web.php` before exposing routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:knowledge-base:prune (daily; manifest declared)`.
- Keep public Blade and cached HTML free of authoring markers, model IDs, permissions, signed editor URLs, and lazy database queries.
- Custom write integrations must preserve invalidation for `knowledge-base` cache tags.

## Screens And Workflow

![Knowledge Base articles admin index](docs/screenshots/knowledge-base-articles-index.png)

![Knowledge Base article edit and version history](docs/screenshots/knowledge-base-article-edit-version-history.png)

- Knowledge Base articles admin index (admin).
- Knowledge Base article edit and version history (admin).
- Knowledge Base public docs index (frontend).
- Knowledge Base public article (frontend).
- Knowledge Base articles admin index with admin sidebar menu open (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/discovery-foundation`, `capell-app/frontend`.
- Admin navigation: declares `admin-resource: KnowledgeBaseArticleResourceContribution`, `admin-resource: KnowledgeBaseCollectionResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: access also governed by package policies: `AbstractKnowledgeBaseResourcePolicy`, `KnowledgeBaseArticlePolicy`, `KnowledgeBaseArticleVersionPolicy`, `KnowledgeBaseCollectionPolicy`.
- Public routes: loads `routes/web.php`; registers `KnowledgeBaseFrontendRoutesContribution`.
- Database changes: package migrations are declared.
- Config: `config/capell-knowledge-base.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:knowledge-base:prune (daily; manifest declared)`.
- Cache tags: `knowledge-base`.
- Commands: `capell:knowledge-base-demo`, `capell:knowledge-base:prune`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Route returns unexpected output | Route cache, middleware, or signed URL setup does not match the package route file | Check the route files listed in `Technical Shape` | Clear route cache and verify middleware before exposing public routes |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |
| Public output leaks unexpected state | Render data, cache variation, or authoring boundary has regressed | Check public Blade, cache tags, and public-output safety tests | Move data loading out of Blade and rerun the package public-output tests |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-knowledge-base.php`](config/capell-knowledge-base.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Discovery Foundation](../discovery-foundation/README.md), [Search](../search/README.md), [SEO Checks](../seo-suite/README.md), [Site Discovery](../site-discovery/README.md).

<!-- prettier-ignore-end -->

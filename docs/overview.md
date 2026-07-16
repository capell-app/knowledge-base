# Knowledge Base

<!-- prettier-ignore-start -->

## What it does for you

Knowledge Base publishes portfolio-wide help articles that visitors can browse and search. It is managed by global administrators, not by site-scoped editors. Build the collection structure first, then create articles within it.

## Create collections

Go to **Knowledge base → Collections**. Give each collection a title, slug, optional key and description, then set its parent and sort order when it belongs in a hierarchy. Use **Visibility** to decide whether the collection is public.

Articles in a private collection are not included in public knowledge-base navigation, search documents, or AI-readable output even if those articles are published.

## Create and publish articles

Open **Articles** and select a collection. Add the title, optional slug and summary, required body, version label, search weight, and AI-readable setting. New articles default to **Draft**; choose **Published** when the current article version should be publicly available, or **Archived** to remove it from public output.

Public visibility requires all of the following:

- the article is **Published**;
- it has a current version and publication date; and
- its collection is public.

Use a higher **Search weight** for an article that should rank ahead of other knowledge-base results. Turn off **AI readable** when a public article should not be included in the package's AI-readable knowledge output.

## Review article history and related help

Saving an article creates a version. The **Versions** relation shows the version label, title, current-version marker, and publication/creation dates; it is an audit view rather than an editor for old versions.

Use **Related articles** to link another article, select a relation type, and set its order. Related links are shown only when the related article also meets the public-visibility rules.

## Good to know

- Article slugs must be unique within a collection. Collection slugs and keys are unique across the knowledge base.
- The article list shows feedback totals and helpful-feedback rate to help prioritize improvements; visitor identifiers and user agents are not exposed in public output.
- This package supplies the knowledge-base content and public routes. Configure any theme navigation or search presentation separately.

---

For how to use Knowledge Base, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->

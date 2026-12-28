# Using Knowledge Base

This guide is for editors who write help content and owners deciding how to structure it. Every step uses the labels you see on screen.

## Using Knowledge Base (editor how-to)

### How to create a collection

1. Go to **Knowledge base**.
2. Click **Create collection**.
3. Name it for a topic your visitors care about (for example "Getting started").
4. Choose its **Visibility**. Visitors read a **Public** collection. A **Private** one stays in the admin.
5. Save the collection.

### How to confirm which collections are public

An earlier version stored a collection saved as **Private** as public. After the update Site Health names every public collection that nobody has confirmed. It is a warning, and it changes no visibility.

1. Open **Collections**.
2. On a collection that may stay public, choose **It is meant to be public**.
3. Open any other, set **Visibility** to **Private** and save. Saving a collection confirms it too.

### How to write and publish an article

1. Click **Create article**.
2. Add a **Title** and write the **Body** as HTML. The plain text field preserves existing HTML exactly when you save an unrelated change; each version stores its own body.
3. Put it in a **Collection** so visitors can find it.
4. Set the article **Status** to **Published** when it is ready. Its collection must also be **Public**. The collection selector labels public and private collections; after saving, check **Public availability**.
5. If the collection blocks publication, use **Edit collection visibility** when permitted. Once eligible, **Open public article** opens the saved canonical path, including the configured prefix and current slugs. Draft and Archived articles remain unavailable.

![Review articles, publication status, collection, feedback, and version state from the admin.](screenshots/knowledge-base-articles-index.png)

### How to edit an article and review past versions

1. Open an article to edit it.
2. Update its title and body.
3. Check the earlier versions listed for the article before you publish the next revision.
4. Save and publish when you are happy.

![Edit an article and review prior versions before publishing the next revision.](screenshots/knowledge-base-article-edit-version-history.png)

### How to organise articles

1. Open an article.
2. Set or change its **Collection**, and its sort order within that collection.
3. Save. The article moves to its new place in the knowledge base.

### How to let visitors find articles

1. Make sure the article **Status** is **Published** and its collection is **Public**.
2. Visitors can then browse its collection and search for it on your site.

## Rolling out Knowledge Base (for owners)

### Turn on first

- A clear set of collections. Decide your top-level topics before writing many articles, so the knowledge base stays easy to browse.

### Add when needed

| Need                       | Enable                           |
| -------------------------- | -------------------------------- |
| Group related help content | A **Collection** per topic       |
| Connect related articles   | Related articles on each article |

### Don't enable yet

- Don't publish half-finished articles. Keep them unpublished until they are ready for customers.

### Who does what

| Role       | First useful screen                          |
| ---------- | -------------------------------------------- |
| Editor     | **Articles**: write and publish help content |
| Site owner | **Collections**: keep the structure clear    |

## Troubleshooting for editors

| What you see                       | What it means                                             | What to do                                                                    |
| ---------------------------------- | --------------------------------------------------------- | ----------------------------------------------------------------------------- |
| My article isn't on the site       | Its collection is private, or its status is not Published | Check Public availability; publish the article and make its collection Public |
| An article is hard to find         | It isn't in a collection, or the collection is unclear    | Assign it to the right **Collection** and name collections clearly            |
| Articles appear in the wrong order | Their sort order needs setting                            | Open each article and set its sort order within the collection                |
| Visitors can't search an article   | It is unpublished or not public                           | Confirm the article is Published and its collection is Public                 |

## Review reader feedback

Open an article and choose **Feedback** to read private comments and filter by **Review status**. Choose **Approve feedback** to mark an entry as reviewed, or **Reject feedback** to exclude its vote from the article totals. Both actions require permission to update the article and ask for confirmation.

Pending votes count immediately. Rejected feedback remains in the review table; approving it restores its vote. If the visitor changes the vote or comment, the entry returns to **Pending review**. Comments are never shown to visitors.

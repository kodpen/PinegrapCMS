---
name: products-of-a-private-page
description: What only a private page lists opens for those who may open that page: products, sets and groups, a page in Drafts or the bin, guest folders, when the kept answer is renewed
module: catalog_reach
---

## Who may open a product, a set or a product group?
- What at least one page lists is open to a visitor who may open one of the pages that list it.
- What no page lists is open: a product sold by its direct link keeps working.
- A product in several groups is open when any listed one of them is. A group no page lists says nothing about its products.
- Staff who may view every folder, and an API client with a key, are not held to it.

## What lists a group?
- A Catalog page or Catalog widget: its group and every enabled group below it (no group chosen = the whole catalog). An order form and the quick add of a cart or an express order: that group alone.
- A product view, a search and a tag cloud only narrow what they show. A running experiment's page counts at the folder of the page it stands in for.

## What of a page in Drafts or the Recycle Bin?
- It counts in the folder it came from, a page in a binned folder by the access that folder had: what only a private page lists stays closed, what an open page listed stays open, also beside a private page that lists the same. Architect (2026-12-25): a doubt is settled towards closed.
- It ends when the page is erased, made open, or the group is taken off it. A page whose old folder is not known or is erased counts as closed.
- A draft that no revision shows in the folder it is meant for (`pg_catalog_reach_was_in()`) opens nothing, also one that was open but has no revision. The product feeds leave every page off the site out.
- An open page that listed the whole catalog and was put away keeps everything open until it is erased.
- The bin's daily purge does not raise the generation: its effect shows after an hour at most.

## Which doors ask?
- One rule, `pg_catalog_group_closed()` and `pg_catalog_closed_products()` in `includes/fn/catalog_reach.php`, loaded by each door where it is needed, never by `functions.php`.
- Every place where a visitor names a product or a group asks; find them by the function's callers. A page answers with its own 404.
- What the shop itself puts before the visitor is not asked again, only a product the visitor names.
- Lines already in a cart, a reorder and old orders stay. A page draws the group chosen for it whole.
- A background pass (`pg_seo_rendering()`) that names a product to a classic product page draws it, for the site's own scores.

## How do guest, registration and membership folders count?
- Guest and registration folders count as open to everyone, as in the search (`check_view_access($folder, true)`). Membership and private folders ask the visitor.
- The product feeds follow the Catalog pages and widgets of public folders alone, from the same reading (`pg_catalog_reach_map()`), whoever asks.

## When is the answer renewed?
- What the pages list is kept in `data/cache/catalog-reach.json` under the page cache's generation, which every save of a page, a layout going live, a folder, a group or a product raises, with the page cache off too; an hour at the longest.
- Only folder ids are kept. Who may open a folder and the groups a product is in are read in the request itself, so a change of access answers at the next request.
- The page cache keeps pages of visitors who are not signed in only, so a kept page never answers a member.

## What does it cost?
- With 4,000 products, 330 groups and 180 pages: about 5 ms to read the pages once after a save, under 1 ms and two queries for a request after that.

## How does a site keep such products open to everybody?
- The product group is listed on a public page too.

Tests: `tests/catalog_reach_test.php`. Related: docs/memory/commerce/private-page-notice.md, docs/memory/designer/catalog-listing-system-widget.md, docs/memory/designer/search-results-catalog-detail-page.md, docs/memory/commerce/product-feeds.md

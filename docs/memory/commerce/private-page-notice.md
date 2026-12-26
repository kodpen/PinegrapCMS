---
name: private-page-notice
description: The notice on Edit Product and the product group form that names the page that keeps the record closed: when it shows, to whom, what it says of Drafts and the bin, what it costs
module: catalog_reach
---

## Where does the panel say that a product or a group is closed?
- Edit Product and Edit Product Group carry one warning when a visitor who is not signed in may not open the record: "Only people who may open the page … see this product." (or "this product group"), the page's name a link to its edit screen (`pg_catalog_reach_notice()`, #20873). Several pages: the first by name and "and 2 more".
- Why: a record only a private page lists is missing from the shop for most visitors, and no panel screen said why.
- A record that is switched off or in the Recycle Bin has none: nobody sees it, whatever the page.

## Which page is named?
- One on the site before one put away, then by name. A page of a running experiment counts as on the site.
- When only pages put away are left, a second sentence says that the page is in Drafts or in the Recycle Bin, still counts there, and that this ends when it is erased, made open or the group is taken off it.
- A draft never seen in the folder it is meant for is named only when no other page lists the group, and not when that folder is open: the rule of `products-of-a-private-page.md`.

## Who gets it?
- Staff who may edit the folder the page is in now, the rule of the page's own edit screen: for a page in Drafts or the bin that is the right to that folder.
- Pages the person may not see are neither named nor counted; with none left there is no notice, also not one without a name.

## What does it cost?
- The kept answer says whether the record is closed; only then the pages are read afresh, for its groups alone (`pg_catalog_reach_closing_pages()`). The kept answer holds no page id.
- Sandbox (2026-12-25): 2 queries more for an open record, 17 for a closed one, the same with 1 group and 1 page as with 41 groups and 41 pages; 2 to 6 ms.

Tests: `tests/catalog_reach_test.php`. Related: docs/memory/commerce/products-of-a-private-page.md

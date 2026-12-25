---
name: item-gone-page-head
description: The page of a product or product group that is gone or switched off (404 or 410): its head is the page's own and says nothing of the item, on classic and designed pages, in every language
module: classic_catalog, widgets_catalog
---

## What does the head of such a page say?
- The page's own title, description and share picture; `og:type` website, `og:url` the bare page. No canonical link, so no language links either (the language pass builds them from it); `noindex`, as tag and as `X-Robots-Tag`; no feed link or RSS icon, no Product, ItemList or breadcrumb. The share buttons name the bare page.
- The same for a visitor and for staff: both get the 404 or 410. The panel's preview of a Catalog Detail page (`from=control_panel`) draws its note as before.

## Who decides it?
- Classic Catalog and Catalog Detail: `pg_catalog_address_gone()` (`includes/fn/classic_catalog.php`), asked by `get_page_content()` before the address is built. It and the drawn page ask the same two functions: `pg_catalog_group_refusal()` (`get_catalog()`, both layouts) and `pg_catalog_item_refusal()` (`get_catalog_detail()`). A new reason to refuse an item goes into them.
- Designed pages: `pg_sw_item_missing()`, set by the widget that found nothing. `$pg_item_gone` in `get_page_content()` is either of the two.
- Not asked: search results, a Catalog page without an address, the shop switched off (`shop-off-order-form-feed.md`), an e-mail, the SEO pass and the search index.

## A designed page with a product list and a product detail?
- Each leaves an address it does not know to the other (`pg_sw_catalog_left()`); when both did, the page answers 404. Before, it answered 200.

Tests: `tests/page_answer_test.php` (`test_item_gone_…`).

Related: docs/memory/commerce/classic-product-page-set.md, docs/memory/commerce/mail-link-thing-gone.md, docs/memory/designer/unread-segment-404.md

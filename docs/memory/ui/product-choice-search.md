---
name: product-choice-search
description: Product choice of the short link screens: up to 50 products printed whole, a longer catalogue searched on the server (product_choice_search.php); which screens still print every product
module: product_choice_search
---

## Which screens choose a product this way?
- The Short Links list's quick edit (Product cell) and the File Manager's short link window. Edit Offer uses the search alone (`offer-editor-products-search.md`).
- Create and Edit Short Link use the picker field (`picker-long-selects.md`) and never carried the list.

## When is the list printed and when searched?
- Up to 50 live products (`pg_product_choice_limit()`, `pg_product_choice_is_long()`) the list is printed whole, as a plain select, so a small shop chooses without typing. From 51 on the page carries only the product the link has and searches the others.
- `pg_short_link_product_source()` gives the address, `''` for a short catalogue: the quick edit field is then `select`, else `search`; the window's select gets `data-pg-source`.

## What answers the search?
- `view_short_links.php?request=products&q=…` for both screens: `pg_product_choice_results()`, one letter or more, at most 50, best match first, the Recycle Bin left out.
- `pg_product_choice_answer()` answers a refusal in JSON with 403; the right is the short links' (`pg_short_link_visible()`, managers and up). A person with the shop right alone is refused, as by the screen (confirmed 1, 2026-12-26).

## How is the chosen product named?
- `pg_product_choice_texts()`: "SKU - name (price)", `[DISABLED]` or `[IN RECYCLE BIN]`, the label `get_product_options()` prints. A product deleted for good has no name: the window asks for one, the quick edit cell stays text.
- The window's options for a link with a product are not kept for the next window (`kept`).

## What did it change?
- With 20,026 products (sandbox, MariaDB, OPcache, 2026-12-26): the list's page 1.7 MB to 0.2 MB, 169 to 30 ms; the window 1.6 to 0.3 s, its answer 1.27 MB to 8 KB, 21,908 elements to 1,894; a search about 75 ms. The queries stayed the same in number (53 and 35).

## Which screens still print every product?
- The calendar event form's Reservation Product, for a person without the shop right (the picker refuses them); everyone else has the picker field.

Tests: `tests/product_choice_search_test.php`, `tests/offer_product_search_test.php`.

Related: docs/memory/ui/list-table-quick-edit-search.md, docs/memory/commerce/short-link-recycle-bin.md

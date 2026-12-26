---
name: offer-editor-products-search
description: Edit Offer's product lists search on the server, the page carries only the products the offer names (#21495); the pgfields:results event; which screens still print every product
---

## What does the page of Edit Offer carry?
- The products its conditions and results name (`_pg_offer_named_product_ids()`, `_pg_offer_products($ids)` in `edit_offer_f.php`): one in the Recycle Bin or disabled is named with its mark, one deleted is not there ("Please select a product").
- A new offer adds one more, `first_product`: the first live product by name, which "Buy X, get Y free" starts with.
- Before, the page carried every product and each list was written whole at every redraw: with 20,000 products and two lists 2.1 MB and 81,646 elements, usable after 3.4 s (MariaDB 10.11) or 3.0 s (MySQL 8.0); now 0.2 MB, 1,546 elements and 0.2 s on both, a search 40 to 80 ms (sandbox, 2026-12-26).

## How does a product list search?
- `data-pg-source="edit_offer.php?request=products"`, two letters or more, at most 50, `pg_product_choice_ids()` of `includes/fn/product_choice_search.php`, the shared product search (`pg_product_search_sql()`): ID / SKU, name, codes and barcodes, the best match first, binned products left out.
- It asks for the screen's right (`USER_MANAGE_ECOMMERCE`, the rule of `validate_ecommerce_access()`) and answers a refusal in JSON with 403.

## How does the editor know a product it has just found?
- `serverSearch()` of `pg_fields.js` fires `pgfields:results` on the select (it bubbles) with `detail.results`. The editor keeps the products of the answer, so that a pick has its name, and takes out of `detail.results` those the condition holds already.
- A listener may change `detail.results`; the menu draws what is left.

## What stays as it was?
- The JSON `offer_save` receives, byte for byte: six saves compared, old code against new (untouched, a binned and a disabled product, a changed result, products added and taken out, the gift template).

## Which other screens hold a list of every product?
- None of the short link screens: they use the same search (`product-choice-search.md`).
- The calendar event form only for a person the picker refuses and while the shop is off; otherwise it is the product picker.
- All Offers reads every product on the server, for names; its page does not carry them.
- Key codes, pop-ups (`edit_auto_dialog.php`) and gift cards have no product list.

Tests: `tests/offer_product_search_test.php`, `tests/pg_fields_test.php`.

Related: docs/memory/ui/product-choice-search.md, docs/memory/ui/offer-editor.md, docs/memory/ui/pg-combobox-server-search.md, docs/memory/commerce/offer-deleted-products.md

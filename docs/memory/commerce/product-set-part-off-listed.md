---
name: product-set-part-off-listed
description: A set's page lists every part its sale hands over: one switched off or in the Recycle Bin by name and quantity alone, its link drawn as text; which readers follow (#21335)
module: bundles, widgets_lists, widgets_lists_product
---

## Is a part that is switched off listed on its set's page?
- Yes, by its name and its quantity, with no link, picture, address name, product code or price of its own: it is sold inside the set, and its own page is not open to the visitor. The code's field gives the name.
- Architect (2026-12-26): a set's page lists exactly what a sale of the set hands over.
- Before, such a part was left out of "Contents of the bundle", so the visitor read fewer things than they got.

## And a part in the Recycle Bin, or deleted?
- In the bin: listed the same way. A sale still takes it, and the set's stock counts it (tried on a sandbox, 2026-12-26). Only an old or damaged row reaches this: a part of a set cannot be binned, nor a binned product be saved into a set.
- Deleted: neither taken by a sale nor listed (both reads join `products`).

## How is the link taken away?
- `pg_sw_list_product_bundle_rows()` gives such a row `unlinked` => `__bundle_item_url`; the list pass (`pg_sw_lists_expand()`) then draws every `<a>` of the row bound to that address as a `<span>` with its classes and content (`pg_sw_lists_unlink()`), a `btn` one as `disabled`. Other links of the row stay.
- The tree of the page is not touched, so a page made from a template installed earlier follows too.
- `unlinked` is a reserved row key like `attr_value_drawn`: any other list may use it for a record with no open page.

## Which readers name what a set holds?
- Before a purchase only the list `product.bundle_items`, on the product page and on catalog cards that draw it.
- The structured data, the RSS product feeds, the classic catalog pages and the storefront API do not name a set's parts; the site API's product read gives product ids and quantities to a key holder.
- An order, its receipt and its e-mails read what the sale kept (`order_item_components`).

## What does it cost?
- No query more than before, none per part: a set with 40 parts, half of them off, 139-140 queries before and after.
- The saving is unchanged: it counted these parts already. No price of a part is printed.

Tests: `tests/widget_lists_product_test.php`, `tests/bundles_test.php` (`helpers/bundle_contents_run.php`), `tests/catalog_bundle_tokens_test.php`.

Related: [[product-set-shown-whole]], [[product-bundles-storefront]], [[widget-lists-product-hunt]]

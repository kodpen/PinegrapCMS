---
name: widget-lists-product-hunt
description: Bug hunt of the product sources of the lists inside a record (widgets_lists_product.php, 2026-12-06): the attributes order fault it fixed and what read clean
module: widgets_lists_product
---

## What was read?
- `includes/fn/widgets_lists_product.php` (the product sources, their row builders and `pg_sw_list_product_read()`), its callers in `includes/fn/widgets_catalog.php` (listing, detail view, the variant redraws of the cross-sell part and the quantity prices), `pg_bundle_contents_of()`, `pg_offer_quantity_breaks()`, `pg_erp_member_prices()`. Tests: `tests/widget_lists_product_test.php`.

## Which fault did it fix?
- "Attributes of the product" showed a product's attributes in attribute id order, not in the order the product builder saved them (`products_attributes_xref.sort_order`, also read by the feeds, the API and AI writing): a product given Colour, Size showed Size first when that attribute was older. The query reads `pax.sort_order` and orders by it, and `pg_sw_list_product_attr_rows()` sorts by it stably, the attribute id breaking ties.

## What read clean?
- Images: main image first, then `products_images_xref` in the shop's order (`data/products-images-xref-columns.md`), each address once, at most 100.
- Bundle contents: a switched-off component (a binned one is switched off) is listed by its name and quantity alone ([[product-set-part-off-listed]]); a component cannot be binned while in a bundle; quantity at least 1; link built as the listing builds a product's.
- Related products: the cross-sell lookup reads enabled products only; prices decoded once for the list pass, sticker price only with a discount.
- Quantity prices: the member's agreed price as the visitor's own when lower; campaigns are weighed inside `pg_offer_quantity_breaks()`.
- An empty list: every product shown gets its rows, empty when it has none, so a list marked Hide when empty hides.

## What was left?
- The variant picker of the detail view still orders attributes by id (`widgets_catalog.php`): its order is shared by all the variants of a group, each of which has its own `sort_order`, so it was not changed.

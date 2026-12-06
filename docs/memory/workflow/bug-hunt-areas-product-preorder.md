---
name: bug-hunt-areas-product-preorder
description: Bug hunt of product pre-order (2026-12-04): what was fixed, what read clean, what was left
---

## Which area and files?
- Products open for pre-order: `includes/fn/preorder.php`, the catalog list and product page widgets (`widgets_catalog.php`), the cart widget, the order view widget, the plain-text receipt, the API's `preorder_date`, the product screen's switch, the arrival date bound in `shipping.php` and the hourly end in `job.php`.
- Hunted in the PR `[iş] Bug hunt — product-preorder`.

## What was fixed?
- On a product page with a variant chooser, picking another variant kept the note of the variant the page was drawn with: an in-stock variant said "Pre-order, ships from …", a pre-order variant said nothing. The variant payload and the get_product answer now carry `preorder`, `preorder_date`, `preorder_label` (`pg_preorder_variant_fields()`).
- With two recipients, a requested arrival date of a recipient sent only from stock was refused because another recipient's line was a pre-order. The bound reads the recipient's own lines now (`pg_preorder_order_lines_sql()`).

## What read clean?
- The hourly end and the live end on the date or when stock is in; the product screen refusing a past or missing date; the API's 422 and 503; stock on cancel (a line sold on pre-order records no stock taken, so a cancel puts none back and the pre-order keeps running); the cart line's label; the receipt mail and plain-text receipt; the Turkish and German texts.

## What was left?
- The order page and the receipts decided the note from today's product: fixed by #13255 (`order_items.preorder_date`, `commerce/product-preorder.md`). The panel order screen and list still never show that an order holds a pre-order line.
- A tracked pre-order product with no stock also shows its out-of-stock message beside the pre-order note (the notice ignores the back order on purpose); left as it is, not a clear fault.

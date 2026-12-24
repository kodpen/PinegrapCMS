---
name: assistant-reach-census-product
description: Census AR2, product: Edit Product parts no kind writes (groups in one list, order form, subscription, gift card, feed) and their helpers
---

## What do the kinds already change?
- `product`: some forty columns (texts, price, tax, shipping, stock switches, quantities, custom fields, notes); `stock`: the count; `product_group` adds or takes a product out of a group; `variant_set` makes a set whole. Each variant is a product of its own, so its price is the `product` kind's `price` on that product.
- The `product` kind also writes the pictures, options, compare-at price, prices by market, catalog name and zones: `workspace-product-reach-change.md`; barcode, customs, pre-order, bundle, stock by location, shelf, shipping points, quantities and tax class: `product-change-all-fields.md`; the sale settings (recurring payment, gift card, Submit Form, Add Comment, order e-mails, contact group, required product, commission): `product-sale-settings-for-both.md`.

## What does the screen change that no kind does?
- Groups in one list: `catalog_group_ids` through `pg_pb_group_links_change()`; the `product_group` kind does it a group at a time.
- Membership and private access: `membership_renewal`, `send_to_page`, `grant_private_access`, `private_folder`, `private_days`, `access_when_paid`; the image code block `code`. Left out on purpose.
- "Price from the feed": `pg_supplier_feed_follow_save()`; "Send to Merchant Center": `pg_merchant_product_push()`.

## What else does a save do that a new kind must keep?
- `pg_pb_update_product()` also: price history (`pg_price_history_record()`), stock events (`pg_product_stock_changed()`), marketplace queue, tag cloud keywords, `product.updated`, the SEO mark, AI field marks, and the screen's audit line (`edit_product.php`).
- Checks before it: `pg_pb_validate_product_post()` and `pg_request_unexpected_lists()`; a binned product is not saved.

Related: docs/memory/workspace/assistant-reach-census.md

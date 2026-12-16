---
name: assistant-reach-census-product
description: Census AR2, product: Edit Product parts no kind writes (pictures, options, groups, market prices, bundle, stock by location, zones, form) and their helpers
---

## What do the kinds already change?
- `product`: some forty columns (texts, price, tax, shipping, stock switches, quantities, custom fields, notes); `stock`: the count; `product_group` adds or takes a product out of a group; `variant_set` makes a set whole. Each variant is a product of its own, so its price is the `product` kind's `price` on that product.

## What does the screen change that no kind does?
- Pictures: `image_name` (the first) and the rows of `products_images_xref`, rewritten whole from `pg_pb_selected_images()`; the API's `api_products_images()` writes the same.
- Options: the product's one option per attribute, rows of `products_attributes_xref` from `variants_json`, rewritten whole; the API takes `attributes` (`api_products_create_attributes()`). Which variant of a set it is stays on the set.
- Address (`address_name`): only when typed, through `prepare_catalog_item_address_name()`.
- Compare-at ("was") price: `pg_pb_compare_at_price_posted()`, where `pg_compare_at_price_ready()`.
- Prices by market: `pg_market_prices_save_posted()` (`includes/fn/market_prices.php`).
- Groups in one list: `catalog_group_ids` through `pg_pb_group_links_change()`; the `product_group` kind does it a group at a time.
- Stock by location: `pg_stock_apply_changes()` (`includes/fn/stock_location_screens.php`), differences to the opened figures; shelf bins `pg_bins_write()` (`includes/fn/product_bins.php`).
- Bundle: `bundle`, `bundle_pricing`, `bundle_discount_bp`, contents by `pg_bundle_items_save()` and `pg_bundle_refresh()` (`includes/fn/bundles.php`).
- Shipping zones: `pg_pb_save_zones()`; shipping points, `container_required`, `preparation_time`.
- Barcode, added only: `pg_pb_apply_barcode()`.
- The product's order form: `form`, `form_name`, its fields by `pg_pb_save_submit_form_fields()`; the "Submit form" and "Add comment" settings (`submit_form_*`, `add_comment_*`).
- Customs (`pg_product_customs_from_post()`), tax class, pre-order (`pg_preorder_from_post()`), `gives_tickets`.
- Subscription and membership: `recurring*`, `number_of_payments`, `payment_period`, `start`, `membership_renewal`, private access (`grant_private_access`, `private_folder`, `private_days`).
- Gift card and order complete: `gift_card*`, receipt BCC, `email_page`, `email_bcc`, `contact_group_id`, `send_to_page`, `required_product`; affiliate commission where the program runs.
- Quantities and choice: `default_quantity`, `selection_type`.
- "Price from the feed": `pg_supplier_feed_follow_save()`; "Send to Merchant Center": `pg_merchant_product_push()`.

## What else does a save do that a new kind must keep?
- `pg_pb_update_product()` also: price history (`pg_price_history_record()`), stock events (`pg_product_stock_changed()`), marketplace queue, tag cloud keywords, `product.updated`, the SEO mark, AI field marks, and the screen's audit line (`edit_product.php`).
- Checks before it: `pg_pb_validate_product_post()` and `pg_request_unexpected_lists()`; a binned product is not saved.

Related: docs/memory/workspace/assistant-reach-census.md

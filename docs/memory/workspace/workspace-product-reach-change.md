---
name: workspace-product-reach-change
description: A product change's pictures, options, compare-at price, prices by market, catalog name and shipping zones (product_reach.php): values, checks, tiers, writers, what is left out
module: product_parts
---

## Which fields, and in what shape?
- Fields of the `product` kind in `ws_change_types()`, update only but for `images` and `zone_ids` (`ws_pr_create_names()`), which a create may carry too (AC3, `assistant-picture-card.md`); a create carrying another one is refused: "set once the product is made". A job's `product_new` answers the same (`ws_assist_rn_check()`, #17838).
- `images` (kind images, [30, 100], `__images`): the whole list of file names, the main picture first; a site address is read as its file name; the empty list takes every picture off.
- `options` (kind options, 20, `__options`): a list of {attribute_id, option_id} or an object attribute => option; one per attribute, written in that order.
- `compare_at_price` (money, column `compare_at_price`): 0 takes the "was" price off (`pg_compare_at_price_value()`); offered only where `pg_compare_at_price_ready()`.
- `market_prices` (kind market_prices, 50, `__market_prices`): an object market id => minor units; null, "" or any zero (0, 0.0, "0.00") takes that market's fixed price off (#15900); only the markets named change. `ws_changes_input()` lays it over the stored prices (`ws_pr_prices_merge()`), so the stored `to` is the whole set and an undo writes it back whole. Offered only where `pg_market_prices_ready()`.
- `address` (kind address, 255, `address_name`), labelled Catalog Name: cleaned by `pg_catalog_address_slug()` when proposed, empty is refused, the same name again is no change. A name another product or a product group holds is refused (`ws_pr_address_taken_sql()` in `ws_pr_check()`): written, it became "name[1]", which the card did not show and which its Undo read as a later change (#15900).
- `zone_ids` (kind zones, `__zone_ids`), Allowed Zones: the whole list; empty is no zone, a create without it gets every zone (`commerce/product-shipping-zones-default.md`).

## What is checked, for whom?
- `ws_pr_check()` from `ws_change_check()` (proposal and apply, so as the person who applies it): each picture a file the image picker offers that person (`pg_picker_where_for()` of kind image); each option of its attribute; a variant set member keeps its set's hold (`pg_variant_set_member_check()`); each market exists.

## Which tier?
- Pictures, options, catalog name, zones 2; compare-at price and prices by market 3: `ws_change_money_kinds()` (money, market_prices) in `ws_change_tier()` and `ws_assist_change_tier()`.

## How is it written?
- `ws_change_write_product()` writes the other fields, then `ws_pr_write()`: pictures and options through `pg_product_images_write()` / `pg_product_options_write()` (`includes/fn/product_parts.php`), which PATCH /products calls too with `api_exec`; prices by market through `pg_market_prices_save()`; the rest as the screen. The product.updated event, the audit line, the marketplace queue and the SEO mark stay the writer's own.

## What is left out on purpose?
- The record drawer draws no input for pictures, options, prices by market or zones (`ws_quick_edit_fields()`); a bulk change skips them (`__` columns) but pictures (`product-pictures-card.md`); no condition reads them (`ws_scheduled_record_types()`), a flow's change box writes them whole.
- The card shows a list as one row ("3 pictures: a.jpg, …").
- What the assistants are told of these fields: `assistant-product-guide.md`. No tool lists the markets, so a market id is known only from the prices a product already has.
- Order form, subscription, gift card, feed and Merchant Center switches stay the product screen's. The rest: `product-change-all-fields.md`.

## What guards it?
- tests/workspace_product_reach_test.php; tests/workspace_product_reach_pictures_test.php (pictures via `pg_product_more_images()`, #16868); tests/workspace_change_limits_test.php (address against products.address_name); tests/workspace_flows_parity_test.php.

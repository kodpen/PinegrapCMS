---
name: stock-locations-moves
description: Stock per location, the operator's side: the Stock locations settings card, the stock history (view_stock_moves.php), the Transfer dialog, the product screen's last moves
module: stock_moves
---

## Where are locations edited?
- Settings › Ecommerce › Stock locations (`pgset-stock-locations`, `includes/settings/commerce.php`): a table row per location (name, address, order, on switch, "Closed to sale" switch), the Default location select under it, and the New location pair behind "Add a location", added on save through `pg_stock_location_add()` (`ui/settings-ecommerce-shipping-stock.md`; the first one seeds the rows, `stock-locations-model.md`).
- `commerce.save.php` runs only when the card's hidden `stock_location_card` was posted and `pg_stock_ready()`: `pg_stock_locations_save_plan()` (pure) checks before anything on the screen is written, marks `stock_location_name[<id>]` / `stock_location_enabled[<id>]` and stops the save (a name changed onto another location's is `name_taken`: the import tells columns apart by name); `pg_stock_locations_save()` writes after the card's columns.
- A location is never deleted, only turned off. The default stays on (`default_disabled`), and the default moves in one statement (`IF(id = ?, 1, 0)`), so there is never none or two. Turning one off: `stock-locations-switch-off.md`.

## How does the history list moves?
- `view_stock_moves.php` (e-commerce managers: `validate_ecommerce_access()` + `pg_stock_moves_user_may()`) on the list table driver: `pg_stock_move_list_source()` is in `pg_list_table_definitions()` as `view_stock_moves`, sorted by date (default, newest first), product, location or change; search covers SKU, product, location, reference, note, user and reason.
- Filters in the address: `product` (the SKU, `products.name`, or `#id`, `pg_stock_product_reference()`), `location_id`, `reason`, `from`/`to` (`pg_date_input_iso()`). `pg_stock_move_filters()` drops what is not known; `pg_stock_move_condition()` binds every value, the period from the start of `from` to the end of `to` in the site's zone. An unreadable value stays, marked, and filters nothing.

## What does a transfer do?
- The Stock transfer dialog posts to the screen (token checked): `pg_stock_transfer()` checks with `pg_stock_transfer_check()` (whole quantity ≥ 1, both locations known, different, the target on), then two `pg_stock_change()` calls with reason `transfer`, `transaction => false`, inside one `START TRANSACTION`; either refused rolls both back.
- After a refused second half the total is written again from the rows (a `products` table still MyISAM keeps the first half's sum through the rollback). A bundle is refused (`bundle`): its rows are never kept up, the sum would replace its cached stock. Both moves share the ref `T<time>-<product>-<from>-<to>` (`pg_stock_transfer_ref()`).
- A product in the Recycle Bin is refused (`recycled`), as Edit Product refuses one (`stock-moves-hunt.md`).
- Filtered by a location, the dialog takes it as From and offers its products; `&transfer=1` opens it.
- Between two open locations the total does not change, so nothing is announced; its bundles are worked out again (`product-bundles-one-location.md`; also: `arrived-goods-waiting-orders.md`, `stock-locations-closed.md`). A refused transfer comes back to the open dialog, fields kept, the field `pg_stock_transfer_error_field()` names marked with `pg_stock_transfer_error_text()`'s sentence.

## What does the product screen show?
- `product_builder.php`'s side column prints `pg_stock_product_moves_card()` in edit mode: the quantity per location, the last 10 moves and a link to the history filtered by `#<id>` (the Transfer dialog takes the filter's text); nothing without locations, for an untracked product or for a bundle.

## What guards it?
- `tests/stock_locations_moves_test.php`: the filters and their condition, the product reference, the transfer check and ref, the save plan (changes only, refusals, forged ids), the reasons' labels and the wiring. `tests/stock_moves_hunt_test.php`: the hunt's faults.

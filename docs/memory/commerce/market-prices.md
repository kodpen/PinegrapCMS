---
name: market-prices
description: A product's fixed price in a market (MK9, 11.0.292): the market_prices table, the "Prices by market" card, the cart charging it, the price:<market> columns of the product export and import
module: market_prices
---

## What is stored?
- `market_prices`: `market_id`, `product_id`, `price` INT (minor units of the market's currency), primary key on both, key on `product_id`. No other column: the owner's yes named the table only (`workflow/decisions-made-schema-54.md`).
- Added by `upgrade_2026_11_0_market_prices()` (11.0.292); in `get_tables()`.
- A price is minor units of the currency it was typed in: the market's currency cannot change while it has a row (`market-currency-change.md`).
- A change writes an audit line and price history: `market-price-history.md`.
- A deleted market (`pg_market_delete()`) and a product deleted for good (`pg_pb_delete_product()`) drop their rows; the Recycle Bin keeps them.

## Where is a fixed price used?
- The cart: `pg_market_cart_price($base_minor, $product_id)` (`includes/fn/market_cart.php`) charges `pg_market_fixed_price()` of the order's market when the product has a row, else the base price converted and rounded by the market's rule. The rule never rounds a fixed price.
- Called from `add_order_item()` and `update_order_item_prices()`; a member's agreed price still wins over both.
- An offer prices the product at the same fixed price: `pg_market_cart_offer_row()` passes `pg_market_fixed_price()`, so `product_price` / `add_product_price` of an offer row take the row's product (`product_id`, else `add_product_id` / `add_product_product_id`). Before #15001 a discounted or added line was worked from the converted base price, so a 10% offer on a product fixed at 25.00 charged 27.89.
- Not yet in the printed catalog prices: `pg_visitor_price()` and `prepare_price_for_output()` take a base amount without a product, so a catalog, search or product page still shows the converted price while the cart charges the fixed one. Issue #18974.
- A marketplace is sent the base price; nothing is queued on a fixed price write. A product feed priced in a market gives the fixed price and the cart's sale price on it (`market-product-feed.md`).

## Where is it set?
- Edit Product, card "Prices by market" (`pg_market_prices_card()`), drawn in the edit mode on a site with a market: one field per market (name, currency code, Off pill), the currency's symbol beside it, placeholder "Converted".
- Only the markets the card drew (`market_price_drawn_<id>`) are written; an empty field takes the fixed price off. A price that is not an amount refuses the save in `pg_pb_validate_product_post()` with "The price for {var:1} is not an amount.".
- A typed price is read by the import's reader (`pg_market_price_cell()`), so "12,50", "1.234,56" and a symbol work; a minus sign is refused.

## How do the export and the import carry it?
- Export: one `price:<market name>` column per market, after the `stock:` columns, the decimal or an empty cell (`pg_market_price_export_headings()`, `_cells()`).
- Import: a `price:` heading is matched to a market by name, case and spaces aside; one naming no market stays in the unknown headings.
- The name is compared through `pg_list_search_fold()`, so `price:TÜRKİYE` is the market Türkiye. Until the commerce bug hunt of 2026-12-16 a plain `mb_strtolower()` left such a heading in the unknown headings and its prices were not imported. An empty cell leaves the market alone, 0 takes the price off, a cell that is not an amount leaves the row out under the not-an-amount list.

## Tests?
- `tests/market_prices_test.php`: the write's changes, a typed price, the posted card, the export and import columns, the card's markup, the wiring.

---
name: product-price-edit-was
description: Edit Product writes the unit price, compare-at price, extra shipping cost, market prices and Enabled only when they were changed on the screen; an option deleted meanwhile is not written back
module: market_prices
---

## Which values does an Edit Product save leave as they are stored?

A value nobody changed on the screen, for `price`, `compare_at_price` (with
its switch), `extra_shipping_cost`, `enabled` and each price of the "Prices
by market" card. The screen posts what each opened with: `price_was`,
`compare_at_price_was`, `extra_shipping_cost_was`, `enabled_was` (edit mode
only) and `market_price_was_<market id>`.

- `pg_pb_drop_unchanged_columns()` (`product_builder.php`, pure) takes the
  unchanged columns out of the row. Both sides go through the box's own
  reader, so `1234.50` rewritten by the money mask as `1.234,50` is no change.
- `pg_market_prices_posted()` leaves an unchanged market out of its list.
- The tag cloud keywords follow the stored switch, not the posted one.

## Why?

A product opened at 100.00 and enabled, raised to 150.00 and switched off
elsewhere (second session, supplier feed, bulk edit, Products list), went
back to 100.00 and on sale when the first screen saved only a stock count,
and the price history recorded the old price as a change (#17899).

## What if both changed the same price?

The last save wins, without a warning. Only the stock count is written over
the opened count alone (`product-stock-edit-was.md`), because checkout moves
it by itself.

## What about a post without the `*_was` fields?

Every column is written, as before. The Site API, bulk edit, duplicate and
the Workspace change card have writers of their own and send none.

## Which columns are not guarded?

The Bundle card and a bundle's Backorder box: contents, Bundle Price and
discount are written together as the screen shows them. A price summed from the
contents is worked out again on every save. Every other column of the form, the
tax rate, texts and switches included, is compared through `opened_values`
(`core/form-left-open-hunt.md`, #20716); the groups and the pictures have their
own guard (`product-group-opened-earlier.md`).

## What happens to an option deleted while the screen was open?

`pg_pb_variants_existing_options()` takes it out of the posted row before the
variant set check and before `products_attributes_xref` is rewritten, so no
row names an option or attribute that is gone. Edit only; Create Product
writes its matrix as posted.

## How is the site's tax rate written in the help under Tax Rate (%)?

With the panel language's decimal mark (8,25); the box and its placeholder keep the
point a number input reads (#17883).

Tests: `tests/product_price_was_test.php`, `tests/market_prices_test.php`.

Related: docs/memory/commerce/edit-product-undrawn-columns-kept.md

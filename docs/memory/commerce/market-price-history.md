---
name: market-price-history
description: What a changed fixed price in a market leaves: one audit line in the market's currency, and rows on the history channel market:<id>, which the reference price line reads; its first row
module: market_prices, price_history
---

## What does a changed fixed price leave behind?
- `pg_market_prices_save()` (`includes/fn/market_prices.php`) does both, so no caller does: Edit Product, the import, the API, the Workspace and the duplicates all write through it.
- The audit trail: one `update` line of the product per save, however many markets changed, one field per market (`price:<market name>`, the export's column heading) with the amounts in the market's own currency: "95.00 EUR" to "89.00 EUR", "8900 JPY" without decimals. A fixed price set or taken off has an empty side. The actor is the trail's own (a person, an API application, the assistant).
- The price history: rows on the channel `market:<market id>`, in the market's currency.

## When is a price no change?
- The first prices of a product made in this request (created or duplicated) write no audit line; the create line stands for them. Their history rows are written.
- A product counts as new when the trail has not read it before the write in this request: every writer that changes a product calls `pg_audit_fetch('products', $id)` first. A new caller that updates a product must too.

## Which history rows are written?
- A changed price: its new amount, source `panel`, `import` or `api`. A price that stood before the channel had a row is written first as `initial`.
- A price set on a product that sold at the converted price until then is an `initial` row: the price before it is not in the channel, so no window reaches back over it.
- A fixed price taken off writes no row. Setting it again writes an `initial` row, and a reader drops the rows before the newest `initial` one.
- The hourly offer pass (`pg_price_history_offer_markets()`) writes what the guest of an open market pays for a product with a fixed price there, `pg_market_product_price_for()`, as an `offer` row, after an `initial` one where the channel has none. The job is in no market, so `get_discounted_product_prices()` keeps the offers it read outside a market too.
- Rows are queued and written every 500 and when the request ends, so an import adds one insert per 500 rows. An import of 10,000 products changing two markets' prices each took 40-44 s against 33-34 s before (20,000 history rows, 10,000 audit lines); with no price changed 15-17 s, as before.

## When does the history of a price older than the history start?
- On the day of the upgrade: `upgrade_2026_11_0_market_price_history()` writes one `initial` row for each fixed price whose product has no row on the market's channel yet, as for the base price (`product-price-history.md`). A rerun adds nothing.
- The row is what the queue would write: the market's currency (the shop's own when the market names none), whole units in a currency without decimals.
- A row of a market or a product that is gone, and a price not above 0, get none. A product in the Recycle Bin does.

## What does the storefront do with it?
- `pg_price_reference_page()` reads the visitor's market's channel for a product with a fixed price there: "Lowest price of the last 30 days" once the window is covered, else "Current price". A compare-at price is a base figure and is left out beside a fixed price.
- The line says "Current price" until thirty days after a channel's first row, for a price older than the history until thirty days after the upgrade.

## What happens to the rows when a market or a product is deleted?
- A deleted market's rows stay with their products, as a removed marketplace account's do; only its fixed prices go. A reused market id reads nothing old: a price set anew writes an `initial` row.
- A product deleted for good takes all its rows. The daily trim treats the channel as any other (`product-price-history-retention.md`).

Related: market-prices.md, market-price-on-pages.md, product-price-history.md, product-price-history-offers.md, product-reference-price.md

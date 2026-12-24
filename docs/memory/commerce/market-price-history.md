---
name: market-price-history
description: What a changed fixed price in a market leaves: one audit line in the market's currency, and rows on the history channel market:<id>, which the reference price line reads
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
- The hourly offer pass writes the price an offer leaves on the fixed price as an `offer` row there too, as on `web`.
- Rows are queued and written every 500 and when the request ends, so an import of thousands of products adds a few statements.

## What does the storefront do with it?
- `pg_price_reference_page()` reads the visitor's market's channel for a product with a fixed price there: "Lowest price of the last 30 days" once the window is covered, else "Current price". A compare-at price is a base figure and is left out beside a fixed price.
- A fixed price that stood before this update and has no row yet has no covered window: the line says "Current price", as before, until thirty days after its first row.

## What happens to the rows when a market or a product is deleted?
- A deleted market's rows go with its prices (`pg_market_prices_delete_market()`), a product deleted for good takes all its rows. The daily trim treats the channel as any other (`product-price-history-retention.md`).

Related: market-prices.md, market-price-on-pages.md, product-price-history.md, product-price-history-offers.md, product-reference-price.md

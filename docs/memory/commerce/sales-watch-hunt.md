---
name: sales-watch-hunt
description: Bug hunt of Sales watch (settings, flow pass, price error shield, return spike, GET /reports/sales-watch, PR #15137): what was fixed, what read clean, what was left
module: sales_watch
---

## What did the hunt fix (PR #15137)?
- Alert texts with a count of one: "Site: 1 orders in 1 hours" (the one-hour window is the first a pass looks at), "in 1 hours" in Payment broken, "1 products sell well below their usual price", "Returns rose on 1 products". The orders, hours and returns sentences take `{suffix:N}`; the price sentence has a singular key of its own, as its verb agrees.
- The price error text read "a bulk price change?. P1: …" and ended a list of more than three with "; ….". A question is followed by a space, an ellipsis by nothing.
- The price error alert named products by SKU (`products.name`) while the return spike and the panel's "Product Name" use `short_description`; both now go through `pg_sales_watch_product_label()`.
- The payment sentence moved into the pure `pg_sales_watch_payment_sentence()` so it is tested.

## What read clean?
- Settings: normalize, encode, the pause end at the next midnight, the posted form (dates in the site format, past pauses dropped), the fold line.
- Flow pass: norm, Poisson and binomial tails, windows against the sync interval, store versus channel alerts, the paused channel left out, the norm cache.
- Price shield: written prices only (offers left out), the weighted median, the brake (5 a pass, 20 a day, more than 5 closes none), the put-back reconcile, the once-a-day key per product, money in minor units throughout (`avg_cost` BIGINT minor units).
- Return spike: windows and lags, the rate fallback to the shop, the nightly claim and the day-parity subject.
- `GET /reports/sales-watch`: presenters, schema, `last_pass`, closed products still off sale.

## What was left?
- A failed products query in the price pass's reconcile reads as "every closed product is gone" (`db_items()` gives `array()` on failure), so a database hiccup drops the `sales_watch_closed` entries: the products stay off sale but leave the report's `closed` list. Not fixed: telling a failure from no rows needs a reader that `db_items()` does not offer.
- A marketplace channel whose last sync is days behind reads its norm partly from hours outside the cached counts (zeros); it only lowers the expectation, never raises an alert.

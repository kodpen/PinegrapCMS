---
name: reference-price-before-first-price
description: Reference price: history rows of price 0 from before a product's first price above 0 are no price it was offered at and do not count in the lowest price of the last 30 days (#21096)
module: price_history
---

## Does a 0 from before the first price count in the lowest price?
- No. Symptom (issue #21096, PR #21100): a bundle priced by its parts showed "Lowest price of the last 30 days $0.00" for 30 days once an offer ran. Its first save records 0, the save of its parts the first price.
- The same row stands behind any product saved with 0 and priced later: screens, API, import, copy, variant, a market's channel.
- A 0 after a real price (given away for a day) counts as any other row.

## How is it read?
- `pg_price_reference_lowest()` marks the rows (`pg_price_history_mark_unpriced()`); `pg_price_history_reference()` leaves the marked ones out. Every page that prints the line reads through it.
- The window's rows begin at the newest one at or before its start, so a first row of 0 does not tell whether a price lies before it: `pg_price_history_priced_before_sql()` asks, one query a page, only for the products whose first row read is 0 (`pg_price_history_zero_first()`).
- Nothing left in the window: "Current price", as for a product with no history.
- An `initial` 0 inside the window: "Current price" too, the time before it is unknown.
- Known limit: retention (13 months) may have removed the real price before a 0 that stood longer than that; such a 0 then reads as one from before the first price.

## Is the first 0 still written?
- Yes. It is what `products.price` held, the API's price history lists it, and the sites that hold such rows are right without a data step.

## Who else reads the history, and is it touched?
- The API's price history lists raw rows; the price struck through on an order line needs a price above the line's; the sales watch takes a usual price of 0 as none. None shows a lowest price.
- Product feeds and the page's structured data do not read the history. Agreed account prices keep none.

Related: product-reference-price.md, product-reference-price-storefront.md, product-price-history.md, market-price-history.md

---
name: ebay-hunt
description: Bug hunt of the eBay marketplace (connection, categories, listings, stock and price, order pull and resume, account deletion notice): what was fixed, what read clean, what was left
module: ebay
---

## What was fixed?
- Account deletion notice: the key look-up (`pg_ebay_public_key()`) called a key unknown when one environment answered 404 while the other's application token or call failed. The notice was answered 412 (no retry by eBay) and counted as a WAF offence against eBay's own servers. Now an environment with no application is skipped, a failed one makes the answer 500 (eBay sends again), and only 404 from every environment asked is 412 (`pg_ebay_key_unknown()`, pure, `tests/ebay_test.php`).
- Listings › listing state read (`mp_ebay_listing_status()`) on a sandbox account with no connection said "Connect an eBay account"; it names eBay (sandbox) now, as the other entries do (`mp_ebay_not_connected()`).

## What read clean?
- Money: `pg_ebay_offer_price()` and `pg_ebay_minor()` round half away from zero on hundredths before any `(int)`; the rate is turned (`pg_ebay_market_rate()`); the order keeps `pricingSummary.total.currency`.
- Order pull and resume: window, step back by dropped orders, 400 on a kept offset, compare-and-write of `order_pull_resume`; unpaid orders wait; `lineItemCost` is before discounts, so the line discount is taken off once.
- Stock and price: untracked stock sends no quantity, retryable faults defer, other non-2xx refuse with eBay's message; per-SKU verdicts of a 207.
- Challenge hash, signature header, PEM, both digests; body cap 16 KB; the copy values in Connections are escaped.

## What was left?
- `publishOffer` is posted with the body `[]` (an empty PHP array); eBay's reference takes no body. Not tried on the sandbox, so left as is.
- A product with push price on and no price is refused whole, its stock not sent either.
- Line tax is kept per unit (`mp_order_line_tax()`, shared importer): a line tax that does not divide by the quantity loses up to quantity − 1 cents. Shared with every marketplace, not an eBay fault.

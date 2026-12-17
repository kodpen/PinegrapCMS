---
name: etsy-hunt
description: Bug hunt of the Etsy marketplace (2026-12-17): what was fixed (no-connection stock batches, prices in currencies without decimals), what read clean, what was left
module: etsy
---

## What was fixed?
- Stock and price: with no connected Etsy account, `mp_etsy_push_stock_price()` answered a plain error, so every row of the batch closed as failed and the change was lost until the product changed again. Now the batch fails as retryable (30 s); a product refused on this side keeps its verdict and the rest is deferred (`tests/etsy_stock_price_test.php`).
- Prices: `pg_etsy_price()` always rounded to the cent, so a shop in a currency without decimals (JPY, VND…) got 12.50 for 12.495 and the stock and price queue saw a change on every pass. It takes the shop's currency now and rounds such a currency once to the whole unit, with a 6-digit guard against float noise (`tests/etsy_listings_test.php`).
- `tests/connect_test.php` loads `fn/etsy.php` itself, so `php tools/test.php connect` no longer errors when the Etsy tests are not run.

## What read clean?
- Token renewal goes through `pg_connect_access_token()` (lock, re-read, refresh token kept when Etsy sends none); a failed renewal answers status 0, which `pg_etsy_retry()` waits on.
- Order pull: window and cursor, 50-page step to the last receipt read, page faults keep the cursor; money through `pg_etsy_minor()` with the divisor (hundredths for every currency), discount shares, the receipt's currency; country from `country_iso`; a receipt without an address keeps its notice.
- Listings: no-connection and faults before the draft go back to the queue or show on the article; the listing id is kept on every verdict after the draft. Shipment: retry on status 0, 429 and 5xx only.

## What was left?
- A listing sent with no connected account shows "Connect an Etsy account on Connections first." on the article and waits for a new send; it is the operator's to fix, so it was kept.
- Untracked products are listed with quantity 0 (disabled offering); shared with how `mp_listing_items()` gives the quantity, not Etsy's.

---
name: bug-hunt-areas-amazon-connector
description: Bug hunt of the Amazon marketplace connector (2026-12-01, PR #12695): what was read, the three faults fixed, the two issues opened, what read clean
---

## What was read?
- `includes/fn/amazon.php` (whole), `includes/api/outbound/connectors/amazon.php` (whole), `includes/connect/providers/amazon.php`, the Amazon row of `mp_providers()`, the parts of `sync.php` (stock batch, order pull, shipment report) and `orders.php` (`mp_import_order()`) it is called by, `pg_privacy_rule_amazon_sql()`, `pg_currency_rate()` and its writer.
- Tests `tests/amazon_test.php`, `amazon_listings_test.php`, `amazon_stock_price_test.php`, `amazon_orders_test.php`, `privacy_retention_test.php` (Amazon rule): all passed before the hunt.

## What was fixed in #12695?
- Prices converted the wrong way: `pg_currency_rate()` holds base units per unit of the currency and was multiplied as it was; now turned round (`pg_amazon_market_rate()`, `commerce/amazon-offers.md`).
- The catalogue search read only its first page of 20 products; now every page by its token, so a barcode's second product is not missed.
- An expired token named in `details` (SP-API's usual shape) was not renewed (`commerce/amazon-connection.md`).

## Which issues were opened?
- #12687: eBay and Etsy convert prices with the same rate the wrong way round (outside the area).
- #12689: an Amazon order pull whose window needs more pages than one pass can read restarts at page 1 and its cursor never moves (needs a decision on keeping state).

## What read clean?
- Regions, marketplaces, the pasted token's identity, the connector test, product types and their schema rows, the new product's body, the offer body and its preview, listing state, the stock and price patch and its pacing, the order package's money and address, the carrier and shipment body, the privacy rule's day.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/marketplace-amazon.md

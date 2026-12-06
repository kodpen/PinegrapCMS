---
name: bug-hunt-areas-merchant-center-push
description: Bug hunt of the Merchant Center push (2026-12-04): what was read, the three faults fixed (market currency, an ended offer kept, the update source left after stopping), what read clean
module: merchant_center_push, merchant_center
---

## What was the area, and what was read?
- 2026-12-04: `includes/fn/merchant_center_push.php`, `includes/fn/merchant_center.php`, the connector `includes/api/outbound/connectors/merchant_center.php`, the queue in `includes/api/outbound/sync.php` (stock and price batch, listing states), `product_feed_job.php`, Merchant Center's page in `connections.php`, the product card and `edit_product.php`'s "Send to Merchant Center".

## What was fixed?
- A feed priced in a market (Product Feeds "Market") was pushed with the base price in the base currency: Google refused it or showed the base figure. The push now prices as the feed does (`pg_product_feed_market_prices()`, fixed market price first); a market switched off fails the batch with the feed's own text.
- An offer that ended or changed wrote no product row, so its pushed sale price stayed in the supplemental source over the feed's price. The daily feed job now queues every product pushed before at priority 9 (`pg_merchant_requeue_pushed()`).
- "Stop using this account" left the supplemental source linked into the feed's rule, so its last price and stock overrode every fetch. Stopping now takes it out of the rule and deletes it (`pg_merchant_supplement_remove()`); a failure is shown with the source's name to delete by hand.
- Tests: `tests/merchant_center_push_test.php`, `tests/merchant_push_test.php`. The live calls (PATCH, DELETE, insert in a market currency) need a Merchant Center account; not run.

## What read clean?
- Verdicts: 401/408/429 and 5xx wait without an attempt counted, a first failure backs off, a 4xx refusal is written on the mapping; the lease keeps two passes from sending one row.
- Who may push: the product screen's form token and Ecommerce access; the Connections page saves only for `connections_commerce_may_manage()`. No token or credential is shown or logged; errors carry Google's message only.
- The mapping refresh keeps the catalogue on a failed read; a product that left the feed loses its row and queue rows; a rejected listing is read again until approved and then queued.
- The issues summary with an empty answer shows zero counts; a failed reading is yellow with Google's text.

Related: docs/memory/commerce/merchant-center-push.md, docs/memory/workflow/bug-hunt.md

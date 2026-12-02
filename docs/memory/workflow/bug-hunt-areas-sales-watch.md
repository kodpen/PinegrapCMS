---
name: bug-hunt-areas-sales-watch
description: Bug hunt of the Sales watch (PR #12858): orders stopped, payment broken, the price error shield, the return spike, the settings and the report route; two faults fixed, one issue, what read clean
---

## What was the area?
- `includes/fn/sales_watch.php` and `sales_watch_returns.php`: the norm and its cache, the windows, the store alert, payment broken, the price error shield (off sale and back, `sales_watch_closed`), the nightly return spike, the settings and pauses (`includes/settings/maintenance*.php`), `GET /reports/sales-watch` and its MCP tool.

## What did it fix?
- The return spike was told while the whole store was paused; it now keeps quiet (`commerce/sales-watch-returns.md`).
- Returns of counter sales counted as units back while their sales were left out, so a shop taking returns at the till saw false spikes; left out now.

## Which issue did it open?
- #12859: an automatic offer on one product at more than half off is judged as a price error and may be taken off sale; needs a product decision (judge `offer` rows of `product_price_history` or not).

## What read clean?
- The shield: at least 5 units and 3 times the norm, the time-weighted median usual price, the brake (more than 5 a pass closes none, 5 a pass, 20 a day), the reconcile before judging (an enabled product goes to `back` for 24 hours, a deleted or binned one leaves the record), the claim-written record, once a day per product, the writer's compare-and-set on `enabled`.
- Flow: the norm windows (whole weeks, the 26 extra hours cover the site's 12-hour windows and a 6-hour-old cache), the marketplace end at `last_order_pull` (moved only by a complete pull), windows under the sync interval dropped, the store alert, payment broken's smoothed share and 5-cart floor.
- The 03:00 claim under the state file's lock, the day-parity subject, the settings normalize, the pause's midnight end, the report's presenters.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/sales-watch.md

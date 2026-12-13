---
name: supplier-feeds-hunt
description: The bug hunt in supplier feeds (2026-12-12): the drop brake counting old closes, the item's currency, a shorter interval, a 0 buy price in the test pull; what read clean
---

## Which area was it?
- Supplier feeds apart from drafts (`supplier-feed-drafts-hunt.md`): the sync (`includes/fn/supplier_feed_sync.php`), readers and price rule (`supplier_feed.php`), the choice between feeds and the reprice (`supplier_feed_choice.php`), the screens (`supplier_feed_screen.php`, `edit_supplier_feed.php`, `view_supplier_feeds.php`) and `includes/api/resources/supplier_feeds.php`.

## What was fixed?
- The mass-drop brake counted a product missing from the feed on every pull, also after it was closed; delistings added up past half and every pull paused the feed again. Now only while the item still had stock (`pg_supplier_feed_drop_sql()`).
- An item's `currency` was written only when the item was made: after the feed's currency changed, buy prices kept the old code, so order line costs, the product's card and the choice between feeds used the wrong rate. Now written with each new buy price; a buy price in another currency than the item's holds nothing (`pg_supplier_feed_item_buy()`).
- A shorter "Pulled" interval waited for the time the old one planned. Save now counts it from the last pull (`pg_supplier_feed_next_run()`); a longer one keeps the plan.
- The test pull showed a buy price of 0 as "Held" at 0,00; the pull reads it as no buy price.

## What was read and found clean?
- Readers: XML skip by index, CSV offset cursor and header names, JSON floats with three decimals, amounts and stock text.
- Price rule, rounding and floor; held prices with Accept, Reject and Accept all; matching by code and barcode with the two-product rule.
- Scan, apply and close: only what moved is written, a person's off stays off, a deleted product dismisses its item, binned products are skipped.
- The choice between feeds and the hand-over of `closed_by_feed`; the reprice after Update Exchange Rates; run rows, failed lines and the 90-day sweep.
- API: list, runs (limit 1 to 250 from the schema, cursor), run with its 409s and dry run.

## What is left?
- A feed deleted while its pull holds the lock: the pull's step can still insert items for the gone feed id; they join no feed and are never read.
- The list's "Last pull" pill shows OK for a feed that is off after Read the feed; the edit screen's Next pull says "After the fields are saved".

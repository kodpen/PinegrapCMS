---
name: marketplace-repricer-hunt
description: Bug hunt of the marketplace repricer (2026-12-12): the Grow limit change that was never sent, the robot's price named "by the rules" on a product row; what read clean
module: marketplace_repricing
---

## What was fixed?
- A Grow while winning limit lowered on the Pricing tab while the robot sends was never sent: `mp_repricer_send_price()` holds the robot's price under the limit at send time, but `mp_pricing_settings_price_keys()` left the limit out, so no requeue ran, and the robot's next pass saw no change to make. Listings stayed over the new limit on the marketplace. The limit now counts while the robot sends (not under Try first).
- Marketplace Products › Products in this shop: a listing's Channel price set by the robot read "by the rules", while the Repricing list said "by the robot". Both now take the words from `mp_repricing_price_from()` and `mp_repricing_price_from_label()`.

## What read clean?
- The robot (`marketplace_repricer.php`): Win and Grow targets, the floor and cap, the 7-day lost price, the day's 4 changes and 10% (with #11768's fix), the state, the log row, the alerts and the failure count.
- Money: steps, caps and the 10% go through `pg_percent_of()` (rounded); no truncating cast on a price.
- The buybox read: due listings, barcode matching without case, unanswered listings waiting an hour, the robot on each stored batch.
- The Repricing view: cards and counts, the SQL of each card, the bin filter on the list and the counts alike, the price log list, the Try first notice.
- The API: presenter, `filter`, cursor paging, the update's field rules and requeue, the 90-day log sweep.

## What was left?
- The price log's "Try first" pill also shows on a row the robot wrote while sending with the account's price sending off (`push_price` 0): nothing was sent, but Try first was off. Not changed: a wording choice.

Related: docs/memory/commerce/marketplace-repricer.md, docs/memory/commerce/marketplace-repricer-robot.md, docs/memory/commerce/marketplace-pricing-tab.md

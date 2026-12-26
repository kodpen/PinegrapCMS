---
name: shop-closed-periods
description: Closed periods of a seasonal shop (config_text shop_closed_periods, #20703): how days are counted around them, what customer rhythm does in and after one, what Sales watch and Stock Planning can read
module: shop_closed_periods, customer_rhythm, customer_rhythm_pass
---

## What is it?
- Architect (2026-12-25, #20703): Rhythm settings has "Closed periods", each with a first day, a last day and "Every year". Before, a shop open from May to September had nearly every customer "Lost" by spring, and flows were told so.
- One `config_text` row `shop_closed_periods`, JSON list of `from`, `to` (Y-m-d), `yearly`; no row when the list is empty. Named for the shop, so Sales watch and Stock Planning can read it later without a schema step. Only customer rhythm reads it now.

## How do I ask how many days count?
- `require_once` `includes/fn/shop_closed_periods.php` (never loaded by `functions.php`), then `pg_shop_closed_ranges(pg_shop_closed_periods(), $until)` and `pg_shop_counted_seconds($ranges, $from, $to)`; `pg_shop_closed_until($ranges, $now)` says whether it is closed now.
- Whole days in the site's time zone; periods that overlap or touch are one.
- "Every year" stands in past years too, and may run over New Year. In a year without 29 February it begins on 1 March or ends on 28 February.
- A passed period stays in the list: old gaps are read again each night.

## What does the form refuse?
- A missing day, a last day before the first (with "Every year" it is read as the next such day), a yearly period of a year or more. A single day is the same day twice: a mistyped date arrives empty, so an empty last day is refused rather than read as one day.

## What does customer rhythm do with it?
- Closed days are left out of the days since the last order and of the gaps between orders. Two orders with less than one counted day between them are one visit.
- Expected 12 months: the open days of the next 365 instead of 365, as the interval is in open days.
- While the shop is closed every pass counts the stages anew and tells nothing: `moved` is false, `stage_before` and `stage_at` stay. So a "Lost" customer can read Regular again.
- The first pass after a period compares with the period's last moment (`pg_customer_rhythm_pass_whole()`), so an order placed while closed is not told, also when no pass ran on the last day.
- The summary keeps the periods it counted with (`closed`). When they count the days up to now differently (`pg_shop_closed_differs()`), the next pass counts anew once without an event. A period still to come changes nothing yet.
- Without a period every figure is as before (a test holds the sum).

## What does not read it?
- The products' days per unit, their due day and the reorder reminder go by the calendar: a reminder names only products that can be bought (#20703), so goods left on sale in a closed period are still reminded of.
- "Days since the last order" on screens, in the API, the CSV and the events counts every day; the contact card says how many of them were closed.

## Tests?
- `tests/shop_closed_periods_test.php`: passes night by night over a winter.

Related: docs/memory/commerce/customer-rhythm.md, docs/memory/commerce/customer-rhythm-curve-change.md, docs/memory/commerce/sales-watch-settings.md

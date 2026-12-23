---
name: recurring-commission-time-zone
description: The daily recurring commission check knows a period already written after the site's time zone is changed: a commission of the profile within two days of the period's start (#18836)
module: ecommerce
---

## How does the calendar check know that a period is already written?
- `update_recurring_commissions()` (`includes/fn/ecommerce.php`) counts a period as written when a commission of the profile (`recurring_commission_profile_id`) has a `created_timestamp` within two days (172,800 seconds) of the period's first moment in the site's time zone now.
- `created_timestamp` of such a row is midnight of the period's day in the zone the site had when it was written; no column holds the period itself.

## Why two days and not the same date, or one day?
- Until #18836 the two dates were compared. After a move from Istanbul to London the stored midnight reads as the evening before, no period matched, and the next check wrote every past month again as Pending: the affiliate was owed twice.
- Zones lie up to 26 hours apart (UTC+14 to UTC-12), so one day is too short for the longest move.
- A profile is monthly or yearly only (`pg_order_complete_commission()`), and the shortest month has 28 days: two days never reach the next period. A shorter period added one day needs its own limit here.

## What does it not do?
- Rows written twice before the fix stay as they are: nothing is removed or voided. The shop marks the second ones Ineligible.
- A period really missing (a check that stopped half way, a profile switched on again) is still written.

Tests: `tests/recurring_commissions_time_zone_test.php`, `tests/recurring_commissions_daily_claim_test.php`. Related: docs/memory/commerce/subscriptions-affiliate-commission.md

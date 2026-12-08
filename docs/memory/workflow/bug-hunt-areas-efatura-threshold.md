---
name: bug-hunt-areas-efatura-threshold
description: The bug hunt in the ERP e-Fatura threshold warning (2026-12-08): last year's day cache read before the year ended, fixed; what was read clean and what was left
---

## Which area was it?
- `includes/erp/efatura_threshold.php` and `tests/erp_efatura_threshold_test.php`: the yearly sums, the rows and their states, the years weighed on a day, the daily cache, the save of the two settings; read with the System Status tile ("e-Fatura Threshold", `includes/fn/system_status.php`) and the "e-Fatura threshold" card (`includes/erp/settings_cards.php`, Site Settings › Accounting).

## What was fixed?
- On 1 January the tile weighed last year with sums cached on its last day: sales made after that read were missing for up to a day, so a threshold crossed on the evening of 31 December showed no red tile until the cache aged out.
- Now `erp_efatura_threshold_cache_fresh()` serves a year's cached sums only when read less than a day ago and, for a finished year, after it ended; a read stamped in the future (a clock set back) is read again. Test: `test_erp_efatura_threshold_cache_fresh`.

## What was read clean?
- The sale SQL: billable statuses, `order_date` (written at completion) in the site time zone, base units at the order's rate, the gift card part, tax off, counter sales out of the internet sum (`orders.type` is NOT NULL, so no order drops out of the CASE).
- Rows: reached at the threshold, near from 80 %, the share cut down, the deadline 1 July of the next year; the years and day rows around 1 January and 1 July; the tile's labels, deadline and link; the card's refusal and save (digits only, up to 1,000,000,000).

## What was left, and why?
- Which sales the internet threshold weighs (internet orders only, not the seller's whole gross sales) is the owner's decision of #1773 (`decisions-made.md`); not changed.
- On 32-bit PHP a threshold above about 21 Milyon TL would overflow the integer products; the project keeps no 32-bit rule for this code, so it was left.
- The card's text says "this year's completed orders" while the tile also weighs last year until 1 July: wording only, left.

Related: docs/memory/erp/erp-efatura-threshold.md, docs/memory/workflow/bug-hunt.md

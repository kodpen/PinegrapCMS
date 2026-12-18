---
name: erp-profitability-hunt
description: The bug hunt of Accounting › Profitability and the order profit pass (2026-12-18): what it fixed, what it read clean, what was left
---

## Which area was hunted?
- `erp_profitability.php`, `includes/erp/profitability.php` and `includes/erp/order_profit.php`: the pass, the split of an order over its lines, rates and target margin, channel filter, period picker, workbook, the accountant's read-only right; with `tests/erp_profitability_test.php` and `tests/erp_order_profit_*_test.php`.

## What did the hunt fix?
- The Channel filter read "All channels" over one channel's figures when the channel was a marketplace account removed since (reached from its By channel row): `erp_profitability_channel_choices()` adds the shown channel, named "Marketplace account #<id>".
- Saving the "Cost rates and target margin" card, or a workbook that could not be written, came back on this month and all channels: both return to the period and channel shown (`erp_profitability_query()`, also the Excel link).
- A refused rate said "Enter a percent from 0 to 100…" with no row named, on a card that lists every payment method, shipping method and account: the message starts with the row's name (`erp_profitability_rate_label()`).
- Tests: `tests/erp_profitability_hunt_test.php`.

## What was read clean?
- The split (`erp_allocate()` sums exactly, own `item:` rows kept, all-free lines evenly), groups, totals, margins on sums, below-target colour.
- Cancelled orders through `erp_order_profit_counted_join()`; the uncomputed note; the 20,000 cap; period bounds by `order_date`.
- Rate and target input, the stale marks of a changed rate, the read-only gate (a sent form refused by `validate_erp_access()`, no Save button), escaping of names and notes, the workbook's rows against the screen.
- The pass: revenue less refund without tax, payment rate on web orders only, shipping split by recipients, marketplace commission per line, product cost rows, the stale, new and recheck parts, a deleted order's rows.

## What was left?
- A typed rate card that is refused loses the values typed; the message names the row. Not changed.
- The break-even list reads the first 20,000 orders of the 90 days, oldest first; past that the newest are left out. No store near it was known; not changed.

Related: docs/memory/erp/erp-order-profit-profitability.md, docs/memory/workflow/bug-hunt.md

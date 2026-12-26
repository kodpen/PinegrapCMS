---
name: erp-transfer-cancel-limit
description: The unpaid bank transfer sweep never touches an order placed before the store's first recorded payment: paid_at 0 there means not known; how the limit is found, kept and told
module: transfer_cancel_wait
---

## Why did the job cancel paid orders of 2015?
- `orders.paid_at` came with 2026.4.4 and no upgrade step filled it, so every older order holds 0, paid or not. With "cancel after N days" on, the general job read them as unpaid: it cancelled them fifty a run, mailed the customers, put the stock back and took the affiliate commissions away (PR #18735).

## Which orders does the sweep leave alone now?
- Those placed (`order_date`) before the limit. There 0 means "not known", not "unpaid"; one that is really unpaid is cancelled by hand.
- `pg_transfer_cancel_may_touch()` is the rule for one order; `pg_offline_payment_cancel_sql()` takes the same limit as `$facts['limit']` (0 = not known = no order). The wait's count and the System Status tile use it too.

## What is the limit?
- On a site of a new installation: the moment it was installed (`config_text` row `new_installation`, `pg_transfer_cancel_installed()`). It recorded payments from its first day; the first transfer marked, or the first run of a scheduled task set up late, left the orders placed before it without "awaiting" and Payment Received.
- Elsewhere (an upgraded site, a restored backup) the smallest `orders.paid_at` above 0, marketplace orders left out (their import writes the order date as `paid_at`); with no recorded payment, the moment it is looked for.
- Found once, by the first run of the general job while commerce is on, whatever the setting says; kept in the `config_text` row `transfer_cancel_limit` and never moved (`pg_transfer_cancel_limit_find()`). `paid_at` has no index, so it is not worked out on every run.
- Nothing else writes a `paid_at` of the past: checkout writes the order's own moment, Payment Received, an ERP receipt and a subscription renewal write now, and the Site API only reads it.
- A new site's first run of all counts the time since the installation as its gap (`pg_transfer_cancel_run_before()`): set up more than a day late, it waits 24 hours before it cancels.
- A limit that cannot be read or stored cancels nobody in that run.

## What does a store hear whose old orders were cancelled already?
- One bell row, once, from the run that stores the limit (action `transfer_cancel_old`): how many, placed between which days, with a link to them on All Orders. They are known by the sweep's own reason in any language of the software. Nothing is taken back.

## Do the screens keep to the limit too?
- Yes, `pg_order_awaiting_payment()` and its SQL twins: docs/memory/erp/erp-transfer-never-came.md.

Tests: `tests/transfer_cancel_wait_test.php`.
Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-transfer-cancel-after-gap.md, docs/memory/ui/ten-year-old-site-hunt.md

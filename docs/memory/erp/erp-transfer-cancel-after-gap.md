---
name: erp-transfer-cancel-after-gap
description: After the general job stood still, cancelling of unpaid bank transfer orders waits 24 hours and the team is told: the gap, the kept state, the bell row, the System Status tile
module: transfer_cancel_wait
---

## What happens when the job comes back after standing still?
- Owner (2026-12-22): cancelling starts 24 hours later, so the team can enter the transfers that came in. Before, the first run cancelled every order whose days ran out in the meantime at once.
- `job.php`, part `offline_payment_cancel`, asks `pg_transfer_cancel_may_run()` as the last condition. A gap opens a wait of 24 hours; every run before its end skips; then the sweep goes on as before and asks each order again before cancelling it.
- A new gap during the wait starts it again. No known earlier run: no wait. Setting 0: not asked, nothing kept.

## How long is a gap?
- Longer than 24 hours and 30 minutes (`PG_TRANSFER_CANCEL_GAP`), read from the general job's last completed run (`pg_cron_last_runs()['job']`; the part runs before this run stamps its own end).
- Why the 30 minutes: a job run once a day that starts some seconds late would open the wait every day, and no order would ever be cancelled.
- For the same reason a run that comes about a day after the one before ends the wait up to 30 minutes early; a job that runs every few minutes keeps to the time the team was told (`pg_transfer_cancel_decide()`, pure).

## Where is the wait kept?
- `config_text` row `transfer_cancel_wait`, JSON `until`, `seen`, `told`; written with `pg_config_text_claim()`, so of two overlapping runs one writes. No column was added.
- `seen`: a job that dies after this part on every tick never moves its completed run. The run that reached the sweep is remembered, or each tick would open the wait anew.
- When the row cannot be written, that run still cancels nobody.

## Who hears of it?
- One bell row a wait (action `transfer_cancel_wait`), on the first run of the wait that finds an order past its time; `told` keeps it to one. For whoever may manage orders (`manage_ecommerce`) while commerce is on; an application needs `orders:read`.
- Not an operations alert: those reach manager and above by role alone (`pg_ops_alert_visible()`), so a user with only the order right would not hear of it.
- The row keeps figures (`title` the number of orders, `order_total` the end, `form_id` the oldest order's date), and each reader gets the sentence in their own language. No device banner, no e-mail.
- It opens All Orders filtered to Awaiting Bank Transfer; when the oldest order is older than the list's default month, the period starts on its day (`pg_transfer_cancel_orders_url()`).
- System Status shows the amber tile Transfers with the same sentence while the wait lasts and an order is past its time; the wait's end goes into the cache's `stale_at` (`platform/system-status-check-rules.md`).

## What is the known drawback?
- It also waits when the panel stayed open and only the job stood still: the team could enter transfers all the time, and unpaid orders keep their stock a day longer. The owner knows this.

Tests: `tests/transfer_cancel_wait_test.php`.
Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/commerce/offline-payment-hunt.md

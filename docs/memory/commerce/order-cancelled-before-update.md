---
name: order-cancelled-before-update
description: Restore Order of an order that 2026.4.10 or older cancelled: its access and membership days are not given a second time, the gift cards that stay expired are named; how such an order is told
module: order_cancelled_before
---

## What did a cancellation of 2026.4.10 take back?
- Only the gift cards the order sold: each ended the day before, with a note that does not say its earlier last day. Stock, event places, folder access, membership days, points and commissions stayed as they were.
- View Order's full refund there wrote `status` `cancelled` alone: no `cancelled_at`, no gift card ended. Such an order is refunded in full, so it is not restored.

## What does a restore after the update do with it?
- It gives no folder access and no membership days: the buyer never lost them. Before, a course of 30 days bought once lasted 60, and a yearly membership two years.
- Staff read it in the question and after the restore, as a notice: they may have taken the access back by hand.
- The gift cards with money on them that still have the end of the cancellation are counted, as a warning: "The 2 gift cards this order sold stay expired: …". Before, the restore said nothing and the customer was mailed that the order stands.
- Stock, places, points and commissions need no such rule: each is given again only from a record the cancellation wrote, and the older release wrote none.

## How is such an order told?
- `pg_order_cancelled_before()`: `orders.cancelled_at` is before the `config_text` row `session_install_since` (written once, by the first update to 2026.11.0 or by the installation), and before the first row of `audit_log`.
- The second condition is for a site that ran an early beta of 2026.11.0: it took access back before that row existed, but its audit trail had begun.
- Without the row every order is read as cancelled by this release.
- `pg_order_restore_preview()` hands it on as `before` (`old`, `access`, `cards`); a new thing a cancellation takes back without a record of its own asks `before`.

Tests: `tests/order_cancelled_before_test.php`, `tests/order_restore_said_test.php`.

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/order-restore-says-missing.md, docs/memory/commerce/order-cancel-folder-access.md

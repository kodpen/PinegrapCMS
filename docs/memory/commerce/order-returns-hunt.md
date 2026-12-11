---
name: order-returns-hunt
description: Bug hunt of order returns and refunds (2026-12-11): the fault fixed, the issue opened, what read clean
module: returns
---

## What was read?
- `order_return.php`, `view_returns.php`, `view_return.php`, `add_return.php`, `return_reminder_job.php`, `includes/fn/returns.php`, `includes/fn/store_credit_refunds.php`, `includes/api/resources/returns.php` and the returns part of `includes/api/resources/orders.php`, the bell lines in `includes/notifications.php`, the event catalogue lines.
- Left out: ERP returns (`add_erp_return.php`), Trendyol returns, carrier return labels.

## What was fixed?
- The approval mail told a guest order's customer "Once the parcel is on its way, you can tell us so on your order page." A guest has no order page to sign in to (`order_return.php` answers only the signed-in owner), so the customer was promised a step they could not take. `pg_return_mail_can_mark_sent()` (pure) now also needs `orders.user_id` > 0; `pg_return_mail_context()` carries `user_id`. Test: `tests/returns_hunt_test.php`.

## What became an issue?
- #15063: a return refund (`manual` or `credit`) and the order screen's refund check the money left under different locks, so both can pass at once and pay the same money twice. The fix needs a lock design (two `GET_LOCK` names in one request, or one shared lock), so it went to the architect.

## What read clean?
- The status moves and the `status_was` guard, the order's return lock in create, staff moves and the refund, the repeat of the same form, the held quantities, the withdrawal window and timing.
- The refund plan and its split between payment money and the gift card part, the bonus base of a store credit refund, the driver refund's refusal and unclear answer, the refund columns, points, tickets and reviews after a refund.
- The cancelled order's refusal on the screen, the API and the reminder job, the reminder stamps, the API's refusal codes and the GET /returns cursors.

## What was not tried?
- No database or sandbox run: unit tests of the pure parts only; the issue's race was read from the code.

---
name: order-view-status-badge
description: The order view widget's status badge shows the status in the site's language (pg_order_log_status()), not the stored key; awaiting payment stays its own text (PR #16475, issue #16483)
module: ecommerce
---

## What does the badge say?
- `__order_status_text` (the Status Badge part of the order view widget) is `pg_order_log_status($order['status'])`: "Complete", "Cancelled", "Incomplete" through `lang()` (Turkish "Tamamlanmış", "İptal edildi").
- An exported order reads "Complete" to its buyer, there and on the printed summary (`pg_order_customer_state()`, #20732): that the shop downloaded its orders is no state of theirs. The panel keeps "Exported".
- An unpaid bank transfer order still reads "Awaiting Payment" (`pg_order_awaiting_payment()`), with the pending colour.
- The badge's colour (`__order_status_stage`) is still read from the stored key by `_pg_order_status_stage()`.
- `__order_status` stays the raw stored key, for designs that compare it.

## What was wrong?
- Before #16475 the badge printed the stored key: a Turkish customer saw `cancelled` or `complete` in lower-case English (issue #16483).

Tests: `tests/order_view_return_kept_test.php` (`test_order_view_status_badge_is_translated`). Related: designer/order-view-return-kept.md

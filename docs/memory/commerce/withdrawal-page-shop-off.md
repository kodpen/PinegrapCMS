---
name: withdrawal-page-shop-off
description: withdraw.php while Commerce is switched off: it answers as long as an order placed before can still be withdrawn from; what is asked, how the answer is kept and what ends it
module: withdrawal_online
---

## Does the page answer while Commerce is off?
- Yes, while an order placed before can still be withdrawn from (architect, 2026-12-26); without one 404. Only the page opens, with no link into the shop; staff answer as ever ([[shop-off-what-is-owed]]).
- `pg_withdrawal_order_still_open()`: one query leaves out the orders delivered before the period began and those without the right, then `pg_withdrawal_order_state()` is asked of at most 100, the newest first. Kept in the `config_text` row `withdrawal_order_open`: a yes for the day (also when more were left to ask), a no for an hour or until the period, the newest order, a delivery date (`pg_shop_off_delivery_changed()`) or the switch changes.
- An order whose delivery was never recorded stays open, so a shop that records none keeps the page.

Tests: `tests/withdrawal_staff_test.php`.

Related: docs/memory/commerce/withdrawal-page.md, docs/memory/commerce/shop-off-what-is-owed.md

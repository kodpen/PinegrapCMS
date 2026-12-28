---
name: return-payment-not-recorded
description: The refund date of a return whose order's payment is not recorded: what View Return, the Returns list, the daily reminder, the API and the customer's order page say (#20697)
module: returns, return_payment
---

## What does a return say while its order's payment is not recorded? (#20697)
- The date and the reminder stay, since the money may be with the courier of a cash on delivery order. Staff read "Payment not recorded: check it, then refund or close the return" in place of "Refund due by" and "Refund overdue"; before, a return nobody had paid for read as an overdue refund.
- View Return: the sentence, then "Last day: …", red once past. Returns list: the date with the sentence under it, whole in Details and on the phone card (rows are one line: `ui/list-table-layout.md`); the export keeps the date alone.
- Daily job: the event `refund_unrecorded` in place of `refund_due` and `refund_overdue`; stages, stamps and counts are the same.
- Staff API (`OrderReturn`): `refund_deadline` (null when no refund falls due) and `payment_recorded` (false: nothing recorded; null without a date); `refund_may_wait`: [[withdrawal-return-money-day]].
- The customer sees no date until a payment is recorded: `pg_return_customer_view()` leaves `refund_deadline` empty for the order page and the storefront API, with nothing in its place.

## When is a payment recorded?
- As View Order's payment pill says: `pg_return_payment_state()` (`includes/fn/return_payment.php`, loaded where needed) gives '' recorded, `part` or `none`. An order marked paid, a card payment and an order on account are recorded. A counter sale with the ERP on and no receipt is not.
- A bank transfer that has not arrived is not recorded, even beside a gift card part.
- A counter sale whose invoice was cancelled in the ERP counts the receipts tied to the order (`pg_counter_sale_received_sql(true)`); before, it read as not recorded with all its money in.

## And an order paid in part?
- The figure is `credit_remaining` of `pg_return_refund_plan()` ([[return-refund-part-paid]]), never a second sum: above 0 the usual words and date stay, at 0 it reads as not recorded (`pg_return_payment_unrecorded()`).
- The list and the API read no plan per row: the list says "Partially paid", the API answers `payment_recorded` true.

## What does the list cost?
- `pg_return_payments_of_returns()` reads all orders at once: 42 selects before; 44 with one row, 46 with 1,000 rows (sandbox, 2026-12-25). (confirmed 1, 2026-12-25)

## Tests?
- `tests/return_payment_not_recorded_test.php`.

Related: docs/memory/commerce/order-returns-reminders.md, docs/memory/workflow/decisions-made-product-373.md

---
name: api-order-payment-and-refund
description: POST /orders/{id}/payment, /payment/undo and /refund (a cancelled order's): the screen's gates and writers, amount check, part, repeats, customer_notice, the sign-in gate
module: order_refund_processed
---

## Which routes record an order's money, and through what?
- All under `orders:write`, with `dry_run`, in `includes/api/resources/order_payment_refund.php`. Each calls the order screen's own writer.
- `POST /orders/{id}/payment` (`orders.payment.record`): Payment Received, `pg_order_record_payment()`, gate `pg_order_awaiting_payment()`.
- `POST /orders/{id}/payment/undo` (`orders.payment.undo`): Take Back Payment Received, `pg_order_unmark_paid()`, gate `pg_order_payment_undo_refusal()`. The answer carries what the screen warns of: `paid_invoice`, `auto_cancel_days`.
- `POST /orders/{id}/refund` (`orders.refund.record`): "Mark refund as processed" of a cancelled order. `method` `manual` is `pg_order_refund_mark_processed()` (`includes/fn/order_refund_processed.php`, the screen's writer too), `store_credit` is `pg_credit_refund_cancelled_order()`.
- Before #19720 an application could read both states and change neither (#19712, #19716).

## What does a repeat answer?
- 200 with `changed` false; nothing is written, nobody is mailed.

## What if the amount sent is another one?
- `amount` and `currency` are optional and only compared: 409 `amount_mismatch` / `currency_mismatch` names the right one and records nothing. A part is never recorded as the whole.
- Awaited is `pg_order_cod_remainder()`: the total less what receipts on the ERP invoice brought. Owed is `pg_order_cancel_refund_owed()`.
- Amounts are hundredths in every currency, as `totals.total`: 5000 yen is 500000.
- Both refund writers take the amount shown as their last argument and refuse another one (`pg_order_refund_shown_refusal()`): the dialog posts it as `refund_owed_was` (a page without it is refused), the route passes what it read. Before, an order restored, refunded in part and cancelled again was marked for an amount nobody saw.

## Why does an order that waits for two payments need `part`?
- The gift cards' part and the order's own payment are two presses on the screen. Without `part` (422) a repeat of the first call would record the transfer nobody reported.
- The route passes the part to `pg_order_record_payment()` as `$only`: when a press on the screen recorded that part since the read, the writer records nothing.

- View Order's form, and a form record's Record an offline payment, post the part they asked about (`payment_part`). When the order waits for another one by now, `pg_order_payment_shown_refusal()` records nothing and says so; before, a page left open recorded the transfer in place of the gift cards' part. A page without the field goes on only while one payment waits.

## What keeps two calls apart?
- The writers' own guarded UPDATEs (`paid_at = 0`, the short amount read, the owing refund states). The payment route also takes the order's cancel lock (`pg_order_cancel_lock()`), so no payment is recorded on an order being cancelled; 409 `order_busy` when it cannot be had.

## What does the customer hear?
- `customer_notice` on a payment: `email`, `none`, `marketplace`, `still_awaiting` (the other payment is awaited, no mail yet), `nothing_new`. The panel cannot leave the mail out, so neither can the route. A manual refund and an undo mail nobody; store credit mails.

## What may an app connected by sign-in do?
- Everything but `store_credit` (`moves_money_path`, 403 `moves_money_closed`, a dry run too): the other calls move no money, credit is money to spend, as `customers.credit.issue`.

## Why has recording a payment no money mark?
- With the ERP on it writes the automatic invoice and its account line, no till, bank or cheque row (tried 2026-12-24). A step that posts the automatic receipt when an order is paid (`includes/erp/auto_receipts.php` holds its setting) makes it move till money: the route needs `moves_money_path` then.
- The undo leaves what ran at the payment, as the screen does (`workflow/decisions-made-product-278.md`). Access sold with an order is given when it is placed, not when it is paid.

## What is left out?
- The refund through the payment service: the panel offers it only on an order that is not cancelled, so a cancelled one is refused it everywhere (architect, 2026-12-24).

Tests: `tests/api_order_payment_refund_test.php`. Related: docs/memory/commerce/gift-card-short-awaiting-payment.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/store-credit-refunds.md, docs/memory/api/api-moves-money-path.md

---
name: order-returns-refund
description: Refund of a received return (PR #936): driver or recorded, suggested amount, the lock, revert on refusal, what is written, the hand-off, the mail
---

## How is a return refunded?
- `view_return.php` draws the Payment Refund card on `received`, or without the goods ([[order-returns-without-goods]]); post `action=refund` → `pg_return_refund($id, amount, method, reference)`.
- `credit`: store-credit-refunds.md
- `driver`: the order's driver (`pg_payment_refund_driver()`) on the order screen's conditions (`transaction_id`, not cancelled/incomplete, money left); `pg_payment_call(…, 'refund', [orders row, minor units, order_items rows])`, its `log` lines written, a refusal shows the service's words. `manual`: money given back another way, optional reference; 0 marks the return refunded when the order screen paid it back.
- The button and both questions say what the picked way does (`pg_return_refund_words()`): refund, record only, store credit now. With several ways it is drawn as "Payment Refund" and the card's script names the way.
- Amount: `pg_return_amount_cents()` (`order-returns-refund-amount-box.md`), more than 0 for a driver; its cap by method: `gift-card-part-owed.md`.

## What does the card suggest?
- The figure the order screen's refund has for the same lines (`erp_order_refund_rest()` on `pg_order_refund_lines()`), never below 0: the order's own lines with the ERP off or without an invoice, else the return invoice's ([[order-refund-lines-without-erp]]). Shipping is never included; staff add it for a whole return. A set's kept part comes off: [[order-returns-set-kept-amount]].
- Several returns: `clothing-shop-exchanges-hunt.md`.
- Invoice lines are matched to order lines by position and product (`pg_return_erp_line_map()`; `erp_order_lines()` writes goods first, in order line order). No match → no hand-off, and `pg_return_refund_estimate()` from order_items.
- Lines the order did not charge (a subscription starting later, `erp_order_charged_items()`) come in the source's `left_out` and get no map entry: always skipped on the order's lines, on an invoice only when the line at that position is not their product.

## How is a double payment prevented?
- Under `GET_LOCK(pg_return_lock_name(order))`: re-read, require `pg_return_can_refund()`, move to `refunded`, then call the driver; a refusal puts it back to the status it had (`refunded_at = 0`), an unclear answer (timeout, unreadable) keeps it `refunded` and books nothing until the attempt is settled (`order-refund-attempts.md`).
- An open attempt of the order holds back every method, store credit and manual too. Refused: a second click, a refund made meanwhile on the order screen too (`refunded_was`, order-screen-opened-earlier.md).

## What is written?
- Money moved ([[order-returns-refund-given-less]], [[order-returns-refund-the-rest]]): `orders.refunded_amount += amount`, `order_refunds` row (`refund_type` `return` or `return_manual`, `transaction_id` = the driver's `refund_reference` (never the typed one) or a manual refund's typed reference, `notes` "Return request #N"). Order status and totals stay (only the order screen's full refund cancels).
- The refund on the return itself (`refund_*`, 11.0.34): order-returns-refund-columns.md.
- `pg_audit('update', 'order_return', …)` with the refund fields; a log line; mail: [[return-mail-tick]].
- Commissions: `order-returns-full-commission.md`.
- Tickets of the returned units: voided, places back (#10773, event-tickets-returns.md).

## What about the ERP return invoice?
- An order with an issued invoice and a person who may write in the ERP (`pg_return_erp_hand_off($user)`, `order-returns-refund-who-issues.md`) go on to `add_erp_return.php?invoice_id=…&back_order=…&refund=<key>`, filled in with the same lines (`erp-return-refund-hand-off.md`); nothing is issued until they save.
- The note under the Payment Refund card asks the same helper (PR #1135, issue #973): anyone else reads that an ERP user must issue it.

Reminders: `order-returns-reminders.md`

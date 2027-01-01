---
name: api-record-numbers
description: The Site API and MCP give the number beside every id of an order, invoice, quote, purchase order and receipt (order_number beside order_id); who gets it, how a page reads it, a new field's rule
---

## What does an answer give?
- Every id field of an order, invoice, quote, purchase order or receipt has its number beside it: `order_id` 1015, `order_number` "1729". The name is the id's with `_number`: `made_by_order_number`, `came_back_order_number`, `parent_invoice_number`, `quote_number`, `purchase_order_number`, `gives_back_receipt_number`, `return_invoice_number`, `invoice_number` of a time entry.
- Why: an assistant over MCP told a return's order by its database id, which is another customer's order number. Pinegrap AI's own reads had the same fault (`workspace/`, #21784).
- `string?`, null for none: a cart and an order not completed have no number (stored NULL or 0), nor has a draft invoice. `came_back_order_number` is an integer, as `last_order_number` beside it.

## Who gets the number?
- A key that may read that record: without `orders:read` the number is null on a gift card and its uses, a campaign, a subscription, a form submission, a booking's deposit order, a commission (`exchange_for_order_number` too) and a recurring commission profile, an event reservation, an ERP invoice and an order's profit; without `erp:read` on a refund's return invoice and a time entry. The id stays as it was.
- A booking's `deposit_state`, `paid_at` and `deposit_refunded` are the booking's own facts: `bookings:read` is enough for them.
- An event's payload is another matter: it keeps the number under the event's own permission (`webhook-record-numbers.md`).
- Where the route itself asks for `orders:read` (returns, proofs, packs, cart quotes, the rhythm report) or `erp:read`, nothing more is asked.

## How is it read?
- From the list's own query where it can join `orders` (cart quotes, subscriptions, a gift card's uses, the rhythm report, form submissions); else `api_rows_numbered($rows, $names)` in `includes/api/record_numbers.php`, one read a table for the whole page, never one a row. The presenter gives it through `api_record_number($number, $scope)`.
- Measured on 10,000 rows, a page of 100: 0.33 ms more for gift cards and returns, 0.93 ms for ERP invoices (three tables), about 0.1 ms for a join.
- A return is presented from a row of `pg_return_load()` without a number: whoever calls `api_order_return_present()` puts it there first, `ws_record_site_return_read()` of Pinegrap AI too, or the answer says the order has none.

## What must a new field do?
- `tests/api_record_numbers_test.php` walks every declared object: an `…order_id`, `…invoice_id`, `…quote_id` or `…receipt_id` without its number fails it.

## What has no number beside it?
- An id under a general name, told apart by a type: `subject` of a notification, `record_id` of a survey answer, `doc_id` of an account transaction, `source_id` of the cash forecast, `entity_id` of the audit log; the `detail` of a dry run; some webhook payloads (`includes/api/outbound/webhook_payloads.php`, `includes/erp/webhook_payloads.php`).

Related: docs/memory/api/api-bookings.md, docs/memory/api/api-returns.md, docs/memory/api/api-subscriptions-list.md, docs/memory/commerce/cart-quotes-api.md

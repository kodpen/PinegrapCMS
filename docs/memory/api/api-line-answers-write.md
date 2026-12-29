---
name: api-line-answers-write
description: "POST /orders/{id}/answers (MCP orders_answers_update): corrects the product form answers of one piece of an order line; what GET /orders/{id} gives for it, answers_was, the refusal codes"
module: order_line_answers
---

## How does a program correct a text the customer typed wrong?
- `POST /orders/{id}/answers` (`orders.answers.update`, scope `orders:write`, dry run): `order_item_id`, `unit`, `answers` as `{field_id, value}`. `api_orders_answers_update()` in `includes/api/resources/order_answers.php`.
- It is the panel's "Edit the answers" over the API: every rule and the write are `includes/fn/order_line_answers.php` (docs/memory/commerce/order-line-answers-edit.md). The handler only reads the API's forms: ids, dates, the read value.
- `unit` may be left out while the line has one form; a line with several is refused with 422 without it.
- Only the fields sent change; one refused field and nothing is written.

## What does GET /orders/{id} give for it?
- On each line: `answers` as before (`unit`, `field_id`, `value`), `answer_fields` (per field: label, type, required, multiple, rich_text, format, max_length, options, changeable) and `answer_units` (per piece: changeable, and when not `reason`, the code the write answers, with `reason_text`).
- One field stands once however many pieces answered it. Both are empty on a line with no form. A shipment's `answers` have neither: the shipping form is not corrected here.

## How is a value sent?
- As `answers[].value` gives it: a date `YYYY-MM-DD`, a time `HH:MM`, a date and time `YYYY-MM-DD HH:MM`, whatever the panel's day order is; "05/06/2026" is refused.
- A field of several choices: its `field_id` once a choice, or the joined text as read. An empty value clears an answer that is not required.
- Rich text is filtered as a visitor's; the answer gives it as stored.

## What when somebody changed the answer in between?
- `answers_was` holds the values as they were read, in the shape of `answers`. One that is no longer stored is refused: 409 `answer_changed`, the message names the present text. Left out, nothing is compared and the later write stands, as in every update of the API.
- The model is `status_was` of a return and `refunded_was` of a refund, which refuse; `values_was` of a form record writes and reports.
- An answer that already reads as sent is no change, so a repeated call answers `changed: 0`.

## Which refusals does it give?
- 404 `not_found`: no such order. 422 `validation_failed`: a line of another order, a piece or a field that is not there, a value the cart would refuse (each in `error.errors`, `answers[<place>]`).
- 409 `order_incomplete`, `order_cancelled`, `piece_not_waiting` (sent, refunded, a counter sale, too old to know), `answer_is_file` (a file or a signature), `answer_changed`, `order_busy`.

## What when the order belongs to a subscription?
- `subscription_id` and `subscription_notice` name the running subscription whose next orders keep the earlier answers, also in a dry run; null otherwise (docs/memory/commerce/subscriptions-answers.md).

## What does it leave behind?
- The audit line and the log line of the panel, with source `api` and the application's name. No webhook: the panel announces none either; `modified_at` moves, so `modified_since` finds the order.

Tests: `tests/api_order_answers_test.php`, over the SQLite shop of `tests/helpers/api_order_answers_shop.php`.

Related: docs/memory/commerce/order-line-answers-edit.md, docs/memory/api/api-order-shipment-answers.md, docs/memory/api/api-returns.md

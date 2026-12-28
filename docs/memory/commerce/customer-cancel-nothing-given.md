---
name: customer-cancel-nothing-given
description: Until when a customer may cancel their own order: only while nothing of it was handed over, used or begun; the reason codes, who asks the one function, who does not
module: customer_order_cancel
---

## Until when may a customer cancel their own order?
- Architect (2026-12-25, #20519): only while nothing of it has been handed over, used or begun. No part cancel: the strictest line closes the whole order.
- `pg_customer_order_cancel_answer($order_id)` (loaded by who asks) returns `can`, `reason`, `line`, `url`, `unread`. The order page and the customer's path of `process_order_cancellation()` both ask it; a new door for signed-in customers must too.

## Which reasons close it? (strictest first)

| `reason` | When |
|---|---|
| `booking` | the order is a booking's deposit, paid or not; the page links to the booking's page until it has ended |
| `form_fee` | the order is a submitted form's fee, paid or not |
| `used` | a ticket was used at the door on any date, or money was taken from a gift card of the order |
| `begun` | an event of the order has begun, paid or not |
| `delivered` | paid, and a line was given with the payment: a file or folder, a start page, membership days, a gift card, or a product with an E-mail Page |
| `label_ready` | a bought label whose parcel has not left; staff cancel both (architect, #20664) |
| `shipped` | a parcel that left (`units-to-send.md`) |
| `handed_over` | a line marked shipped without a parcel, or goods of a counter sale (`orders.type` `local`) |

- "Delivered" is open while the order is unpaid, and for a pre-ordered file whose day has not come. No download is recorded or asked. A right of withdrawal is never this button.
- "Begun" is read in the site's time zone, which event times are written in. An all-day event begins with its day; a line with its own date by that date; a series sharing its places by its first date still in the calendar. An event since deleted closes nothing by its time, but a ticket of it used at the door does.
- A date removed from the calendar (architect, 2026-12-28, #22721): removed before its hour it does not take place, closes nothing and is refunded as any other; removed at its hour or later it took place, and `begun` stays. The time: `at` in the row of `event-date-back-notice.md`.
- `ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED` `false` lifts `label_ready`, `shipped` and `handed_over` alone.

## What if the answer rests on something that is gone?
- Architect: what could not be read never refunds by itself. The customer may still cancel, but `unread` is true and staff refund (`refund_status` `manual_required`), whatever `ECOMMERCE_ORDER_CANCEL_AUTO_REFUND` says.
- `unread`: a line's event is deleted or has no readable day; a removed date whose hour has passed, the time of its removal not kept; a paid line's product is deleted; no lines; a line sells the product of a booking's deposit or a form's fee and no booking or form names the order (cancelled bookings go after 400 days, Audit trail lines with their years).

## What does the customer see?
- One sentence per reason (`pg_customer_order_cancel_text()`), on the page and in the refusal. It stands in `__cancel_status` as long as the reason does, with the link of [[withdrawal-links]]; a layout with no `__cancel_status` gets it above the widget.
- `shipped` answers `?cancelled=shipped`, every other reason `?cancelled=closed` (status `closed`).
- `pg_sw_order_cancel_drop()` takes the form out where a layout has no `can_cancel` condition around it.

## Who is not asked?
- Staff, the API with a staff key, the unpaid-order job, a marketplace.
- The delete of a form record by its sender: `$ask['fee_record_deleted']`, obeyed only beside `unpaid_only`, by `form_fee_delete.php`.
- The refusal comes before the payment service is asked.

Tests: `tests/customer_order_cancel_test.php`

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-shipping-gate.md, docs/memory/commerce/order-cancellation-config.md, docs/memory/designer/custom-form-fee-record-deleted.md

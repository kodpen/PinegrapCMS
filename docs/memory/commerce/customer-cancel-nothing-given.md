---
name: customer-cancel-nothing-given
description: Until when a customer may cancel their own order: only while nothing of it was handed over, used or begun; the reason codes, who asks the one function, who does not
module: customer_order_cancel
---

## Until when may a customer cancel their own order?
- Architect (2026-12-25, #20519): a customer cancels their own order only while nothing of it has been handed over, used or begun. No part cancel: the strictest line closes the whole order and is named.
- `pg_customer_order_cancel_answer($order_id)` (`includes/fn/customer_order_cancel.php`, loaded by who asks) returns `can`, `reason`, `line`, `url`, `unread`. The order page and the customer's path of `process_order_cancellation()` both ask it; a new door where customers act under their own sign-in must too.

## Which reasons close it? (strictest first)

| `reason` | When |
|---|---|
| `booking` | the order is a booking's deposit, paid or not; the page links to the booking's own page until the booking has ended |
| `form_fee` | the order is a submitted form's fee, paid or not |
| `used` | a ticket was used at the door on any date, or money was taken from a gift card of the order |
| `begun` | an event of the order has begun, paid or not |
| `delivered` | paid, and a line was given with the payment: a file or folder, a start page, membership days, a gift card, or a product with an E-mail Page |
| `shipped` | a tracking number, as `_order_has_shipped()` |
| `handed_over` | a line marked shipped without a parcel, or goods of a counter sale (`orders.type` `local`) |

- "Delivered" is open while the order is unpaid, and for a pre-ordered file whose day has not come. No download is recorded or asked. A right of withdrawal is a statement to the shop, never this button.
- "Begun" is read in the site's time zone, which event times are written in. An all-day event begins with its day; a line with its own date by that date; a series sharing its places by its first date still in the calendar. An event since deleted closes nothing by its time, but a ticket of it used at the door does.
- `ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED` `false` lifts `shipped` and `handed_over` alone.

## What if the answer rests on something that is gone?
- Architect (2026-12-25): what could not be read never refunds by itself. The customer may still cancel, but `unread` is true and the refund is staff's: `refund_status` `manual_required`, whatever `ECOMMERCE_ORDER_CANCEL_AUTO_REFUND` says. The Site Log names the refund to make and says to check first.
- `unread`: a line's event is deleted or has no readable day; a paid line's product is deleted; an order without lines; a line sells the deposit product of a booking service and no booking names the order (cancelled bookings go after 400 days). A product sold both alone and as a deposit is refunded by staff too.
- A deleted service closes nothing less (the booking names the order), nor does a deleted form (`pg_form_fee_record_gone()`, by the Audit trail's line).

## What does the customer see?
- One sentence per reason (`pg_customer_order_cancel_text()`), the same on the page and in the refusal. It stands in `__cancel_status` as long as the reason does; a layout with a cancel form and no `__cancel_status` gets it above the widget.
- `shipped` answers `?cancelled=shipped`, every other reason `?cancelled=closed` (status `closed`).
- `pg_sw_order_cancel_drop()` takes the form out where a layout has no `can_cancel` condition around it.

## Who is not asked?
- Staff, the API with a staff key, the unpaid-order job, a marketplace.
- The delete of a form record by its sender: `$ask['fee_record_deleted']`, obeyed only beside `unpaid_only`, one caller (`form_fee_delete.php`).
- The refusal comes before the payment service is asked and before anything is written.

Tests: `tests/customer_order_cancel_test.php`

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-shipping-gate.md, docs/memory/commerce/order-cancellation-config.md, docs/memory/designer/custom-form-fee-record-deleted.md

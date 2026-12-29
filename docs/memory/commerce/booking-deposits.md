---
name: booking-deposits
description: Booking deposits (BK9a): booking_services.deposit and deposit_product_id, bookings.order_id and paid_at (11.0.169), the deposit order, marked paid from the order's completion, confirm or requested
module: booking_deposits
---

## What is stored?
- Step `upgrade_2026_11_0_booking_deposit()` (11.0.169, decided in #6632, `workflow/decisions-made-schema-10.md`): `booking_services.deposit` (minor units, 0 = none), `deposit_product_id`; `bookings.order_id` (INDEX `idx_order_id`) and `bookings.paid_at` (0 = unpaid). The booking points at the order, the order carries nothing. Readers call `pg_booking_deposit_ready()` first.

## When does a service ask for a deposit?
- `pg_booking_deposit_due()`: deposit > 0, a product, a price > 0 and deposit <= price; else null. Settings › Bookings (`pg_booking_deposit_clean()` inside `pg_booking_settings_service_clean()`) refuses a deposit above the price or on a free service (`deposit`) and one without a product (`deposit_product`).
- The Deposit box and the product picker (`pg_picker_product_field()`: every product outside the Recycle Bin, searched on the server) are drawn in a service's drawer once the columns exist. With the store off they are drawn disabled, with the line that deposits are taken as an order and wait while Commerce is off: a disabled box is not posted, and a posted row without the boxes leaves the stored deposit as it is. Before, they vanished with the store off (#11008).
- Before, it was a select of the first 2000 products by name: a later product could not be chosen, and nothing said so. With the store off the box shows the product's name alone.

## How is the order written?
- `pg_booking_deposit_order_write($booking_id)`: the form fee's one-line order (`pg_form_payment_order_columns()` + `pg_form_payment_order_insert()`, shared with `forms`), billing from the booking's name (split on the last space), e-mail, phone, user. Offline payment is allowed when the store allows it ("paid on arrival"). A booking with an order keeps it, so a retry charges the same order.
- A gift card as the deposit product (the fee comes off the dress later): the line gets its `order_item_gift_cards` row, sent to the buyer's own name and e-mail, so the card is mailed once paid. A form's fee does the same. Before, the card was made and nobody was told its code.

## How is it marked paid?
- `pg_booking_deposit_mark_paid($order_id)`, called beside `pg_form_payment_mark_paid()` by `pg_order_complete()` (only when the completion wrote `paid_at`) and `pg_order_mark_paid()`. Under the staff lock, one UPDATE joined on `orders.paid_at > 0`, `bookings.paid_at = 0` and the status it read. An offline completion marks nothing.
- Held/requested with a live or no hold → confirmed; a hold that ran out → confirmed again while its time is free, else an open request awaiting a refund ([[booking-deposit-late-payment]]); confirmed/no_show/done and a booking someone cancelled only record the payment. A cancel ends the unpaid order: [[booking-cancel-deposit-order]].
- A row never announced (a hold) gets its manage token here and `pg_booking_created()` (created + confirmed mails); requested → confirmed calls `pg_booking_changed($id, 'confirmed')`.

## How does the visitor pay?
- The widget's payment, the hold kept during it and paid on the screens: [[booking-deposit-payment]] (BK9b).

## Tested?
- `tests/booking_deposit_test.php`: the boxes, what is due, the order columns, the outcomes, the paid statement and its event, the lock, the wiring. No database run.

---
name: booking-deposits-hunt
description: The bug hunt of booking deposits (2026-12-17): what it fixed (a late deposit's request confirmed without its slot), what read clean, what was left for a decision
module: booking_deposits
---

## What was the area?
- `includes/fn/booking_deposits.php`, `booking_deposit_pay.php`, `booking_manage.php`, `booking_retention.php` and their callers: `booking_slots.php`, `booking_manage.php`, `edit_booking.php`, the API's bookings resource, the order completion and Payment Received (`pg_order_paid_steps()`), the erasure. The visitor flow and messages were hunted before ([[booking-visitor-hunt]], [[booking-messages-links-hunt]]).

## What did it fix?
- A request left by a deposit paid after its hold ran out has no slot (`slot_at` NULL). Confirmed from Bookings or the API it stayed without one, so the unique key kept no other booking off its start: `pg_booking_agenda_status_sets()` now writes `slot_at = start_at` on requested → confirmed; 1062 is "Another booking has this time…" / 409 `slot_taken` ([[booking-deposit-late-payment]]).

## What read clean?
- Amounts: the deposit box goes through `pg_booking_settings_price_cents()` (`round()`, no cast), stored and charged in minor units, the order in `BASE_CURRENCY_CODE` with tax 0, deposit at most the price.
- A repeated payment callback: `pg_booking_deposit_mark_paid()` writes only `WHERE bookings.paid_at = 0 AND orders.paid_at > 0` and the status it read, under the staff lock; a gift-card shortfall holds it.
- Confirmed only once paid: card → the order's completion; offline → a request; the hold is kept under the lock before every charge, and a hold gone is "expired" before any charge.
- A double-posted confirm cannot write two deposit orders: file sessions serialise one visitor's requests and the order is reused.
- Return page: `pg_booking_pay_page()` refuses `//` and other hosts; the pay form carries the form token and the hold rate limit.
- Retention removes only cancelled rows after 400 days; the erasure keeps a refund-owed request and unlapses given-back holds.

## What was left?
- The manage page lets the customer cancel a request whose deposit awaits a refund (`pg_booking_manage_rights()`: requested, before the cancel window). The cancel turns its badge into "Deposit paid", so the owed refund leaves the agenda, the same symptom the erasure avoids. Refusing the cancel or keeping the refund state on a cancelled row is a product decision, for the architect.
- A deposit order refunded or cancelled on the order screen leaves the booking's "Deposit paid"; the refund is made by hand by decision.

---
name: bug-hunt-areas-booking-retention
description: Bug hunt of booking retention (2026-12-09): the 400-day delete of cancelled bookings, its bounds, the erasure of a person's bookings; one fault fixed (a lapsed hold rebooked after an erasure)
module: booking_retention
---

## What was read?
- `includes/fn/booking_retention.php`, its caller in `job.php`, `_pg_privacy_erase_apply_bookings()` and the `bookings` entry of `pg_privacy_erase_tables()` (`includes/fn/privacy.php`), the deposit payment path (`pg_booking_deposit_mark_paid()`, `includes/fn/booking_deposits.php`), `tests/booking_retention_test.php`.

## What was fixed?
- An erasure left the person's lapsed holds (status `cancelled`, `hold_until` > 0, kept so a late deposit can book again) as they were. A deposit paid after the erasure booked the anonymised row again as confirmed, drew a new manage link and fired the created event. Now the erasure sets `hold_until` 0 on them too (`pg_booking_erase_unlapse_where()`); the payment is only recorded, as for a booking the erasure cancelled itself. Test: `test_booking_erase_unlapse_where`.

## What was checked and found right?
- The delete takes only `cancelled` rows whose `GREATEST(updated_at, created_at)` is before now minus 400 days; a booking changed today stays; a row never stamped counts by its creation (every INSERT writes both times). A cancelled row has no slot (`slot_at` NULL), so a start still ahead blocks nothing.
- The job run twice or in two ticks at once: the DELETE repeats harmlessly; the state file is written only once a batch comes back short.
- The erasure's cancel stays inside the person's rows (`user_id` or `email`), skips a booking under way or past and a request without a slot (refund owed); run twice it finds no row (user_id 0, email a token). The deposit order and `order_id` / `paid_at` stay.

## What was left and why?
- A hold the visitor abandons (no deposit, nobody books the same start, no Back) stays `held` for ever: the retention keeps every status but `cancelled` ([[booking-retention]]). Pruning old expired holds would change that rule, so it is not done here.
- A lapsed `held` row whose start is already past is not touched by the erasure (the cancel needs a start ahead); a late payment for it follows the deposit rules of `booking-deposit-late-payment.md`.

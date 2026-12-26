---
name: days-ahead-by-calendar
description: A price notice's days, the exemption check, the booking horizon and a survey follow-up's due date are counted in calendar days, never now + days * 86400
module: subscription_renewal, subscription_exemption, subscription_vat, bookings, booking_manage, widgets_booking, feedback_followup
---

## How is "N days from now" counted for a renewal's price notice, the exemption check, the booking horizon and a follow-up task?
- In calendar days, at the same time of day (PR #21419). Adding 86400 seconds a day is an hour off once a clock change falls inside the days, and a day off near midnight.
- Price notice (`pg_subscription_price_effective_at()`) and the exemption's day (`pg_subscription_exemption_state()`): `pg_calendar_days_later()`, in the site's zone.
- The window in which a VAT id is asked again (`subscription_vat.php`): `pg_calendar_days_later()` forward in `pg_subscription_vat_run()` and back in `pg_subscription_vat_asked_now()`; the two mirror each other, or an id is asked twice.
- Booking horizon: a `DateTime` in the policy's own zone moved with `modify('+N days')`, the same in `pg_booking_slots()`, `pg_booking_manage_months()` and `pg_booking_month_days()`; the three must agree, or a month or day is offered without its times.
- A low score's follow-up task (`pg_feedback_followup_input()`): `pg_calendar_days_later()`.

## What does the customer's 14 days' notice promise?
- The changed price is charged "from the first renewal that is at least 14 days away": no charge before the 14th calendar day at the notice's time of day takes it. Before, in autumn a charge late on the 13th day could, and in spring a charge exactly 14 days later was put off by a whole period.

## Which day counts stay in seconds, and why?
- A renewal held for days and the end of the accountant's link: what is shown and what is applied are the same seconds.
- The made-up charge day of a stopped subscription's address change (`subscription_address.php`): the notice's days and one more, in seconds. Any day the notice can be given for serves, the spare day is longer than the hour, and its date is not shown.

Tests: `tests/days_ahead_by_calendar_test.php` (both clock changes in America/New_York and an ordinary day).

Related: docs/memory/commerce/recurring-calendar-days.md, docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/bookings-model.md

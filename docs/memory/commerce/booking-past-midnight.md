---
name: booking-past-midnight
description: Booking hours that go past midnight: typed as two ranges, a service may run from the first into the next day's, which day a start belongs to, what ends the hours at midnight
module: bookings
---

## How are hours past midnight kept?
- As two ranges: Friday `21:00`-`24:00` (typed `00:00`, `ui/booking-settings-hours-ranges.md`) and Saturday `00:00`-`02:00`. One range that ends before it starts is refused.

## May a booking run across midnight?
- Yes (#19083): `pg_booking_slots()` lets a service that starts in a range ending at `24:00` go on into the next day's first range when that one starts at `00:00`. `pg_booking_day_ranges()` gives a day's hours (special hours, else none on a holiday, else the weekly ones) for both days.
- Before, a 90 minute service was not offered after 22:30 by a branch open until 02:00.
- A start after midnight belongs to the next day and is listed there only.
- A service of 24 hours stays inside its day and starts with it, whatever the slot step: started later it would take two days.
- A gap at midnight, a day off, a holiday or shorter special hours of the next day end the hours where they say.

Tests: `tests/three_branches_hunt_test.php`.

Related: docs/memory/commerce/bookings-model.md

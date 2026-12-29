---
name: booking-manage-month
description: Which month "Move to another time" opens at on a customer's booking page: the booking's own, a chosen one first, the first one shown for a booking past the horizon (#23002)
module: booking_manage
---

## At which month does "Move to another time" open?
- At the month of the booking's own start in the site's zone: `pg_booking_manage_month()` (`includes/fn/booking_manage.php`), asked by `booking_manage.php`.
- A month in the address (`&m=`) wins while the calendar shows it (`pg_booking_manage_months()`). Anything else there counts as none.
- A booking outside the months shown (the horizon was shortened since) opens the first one.

## Why?
- It opened at the current month. The link of a January booking, opened in December, said "No free times this month." with the free times one arrow further on, and the customer took it that the booking cannot be moved.

Test: `tests/booking_manage_test.php`.

Related: docs/memory/commerce/booking-manage.md

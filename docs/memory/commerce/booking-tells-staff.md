---
name: booking-tells-staff
description: Who is told in the bell and on their devices when a customer books, moves or cancels a booking: the booking's staff member, else whoever manages bookings; what is told to nobody
module: booking_staff_bell
---

## Who hears that a customer made, moved or cancelled a booking?
- The booking's own staff member: one bell row (action `booking_customer`, `target_user_id`) with a device notification, `pg_booking_staff_bell()` in `includes/fn/booking_staff_bell.php` (#19190).
- Whoever manages bookings (roles 0-2; one shared row, `target_user_id` 0) when that member has no account, a disabled one, or a user-role account that no longer takes bookings and so cannot open it.
- Before, no member of staff was told: a booking was found only on the agenda.

## What is told to nobody?
- What a colleague, the panel, the API or a flow does to the booking (a deposit order cancelled or refunded with nobody asked is told: [[booking-deposit-given-back]]). `pg_booking_changed()` therefore never writes the row; the customer's paths call it: `pg_booking_created()` for a source `site` or `link` (`pg_booking_confirm()` passes its own source, so a visitor's hold confirmed by a colleague is not told), `pg_booking_manage_cancel()` and `pg_booking_manage_move()`.
- What a person did themselves: the signed-in account and the booking's own customer account. A staff member who books their own time gets no row and nobody else does; a manager's shared row is marked read for them.
- A hold, and a hold that lapses unpaid: it never was a booking. One with a deposit is told once it is paid (`pg_booking_deposit_mark_paid()`), as a request when its time was lost.

## What does the row say, and where from?
- `title` is the booking's number, `reference_id` its id, `order_total` what happened and the start it happened to (`rescheduled 1798479000`): two moves in a row each keep their own time.
- The service and the customer are read from the booking when the line is drawn (`pg_booking_staff_bell_display()`), so an erased customer's name does not stay in the bell. The time is in the site's zone. The device banner carries the same line.
- "Booking request" while it waits for the staff's yes, "New booking" when confirmed at once, "Booking moved", "Booking cancelled". It opens `edit_booking.php`.
- `pg_booking_staff_bell_open_to()` asks at every drawing and at the send whether the person may still open the booking; an application needs `bookings:read`. The row goes with its booking (`pg_notification_record_kinds()`).

## Can a person switch it off?
- As a new order: the switch "Notifications on this device" in the bell's foot. The site's kinds have no switch each, and quiet hours hold Workspace lines only.

## What does not exist, so is not told?
- A booking has no waiting list and no series, and a customer's move keeps the staff member.

Test: `tests/booking_tells_staff_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/notification-links.md

---
name: closed-for-a-holiday-hunt
description: Bug hunt of a shop closed for a holiday (30 December to 3 January and one day in the middle of a week): where a closed day is kept, who reads it, what was fixed, what read clean
---

## Where is a closed day kept, and who reads it?
- Three places, none of which reads another: a shipping method's excluded dates (`excluded_transit_dates`, by method), a Workspace holiday (`ws_events`, `kind` holiday, company or department, "Every year"), and a staff member's days off and special hours (`booking_staff.exceptions`).
- Workspace dates ask `ws_day_off()` and `ws_next_workday()` (`includes/workspace/workdays.php`); delivery dates are worked out in `pinegrap/shipping.php`.
- Bookings read both: a holiday closes the day, special hours on a date open that date for that person (`pg_booking_ws_ranges()` in `includes/fn/bookings.php`).

## What was fixed?
- Special hours given to a member of staff on a public holiday offered no time, on the site and in New booking, though Site Settings › Bookings says they do: the holiday came in as a busy range over them. The holiday is now cut at that day's midnights, by the event's `kind`; the other closed days, leave and meetings still take their time, and the closed days beside it keep no buffer from it.
- "Also quiet on the days I do not work" read only the weekdays: a push woke the phone on a public holiday and in the person's leave (`quiet-hours.md`).
- The daily digest counted a closed day as a working day: an order paid on the last open day was "not shipped for over two working days" on the first one (`workspace-daily-digest-sheet.md`).

## What read clean?
- Ship and delivery dates over the year's end (`get_ship_date()`, `calculate_delivery_date()`): excluded dates are left out both ways. A carrier's live date is the carrier's own.
- Repeating and scheduled tasks, reminders, approvals and flow waits (`ws_day_off()`), the walk-in queue, "tomorrow" in reminders and the digest, offers whose last day is closed.
- Delivery Tower counts a holiday as a working day by its own rule (`commerce/delivery-tower-rules.md`).

## What was left?
- The ship date of a requested arrival date ignores the weekdays a method does not ship on: issue #18647.
- Not there at all, so no fault: one closed-days list that shipping, bookings and the Workspace share; an ERP due date moved off a closed day; rental days.

## Tests
- `tests/closed_for_a_holiday_test.php`.

Related: docs/memory/workspace/working-calendar-hunt.md, docs/memory/commerce/arrival-dates-hunt.md

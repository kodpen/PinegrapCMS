---
name: booking-agenda-hunt
description: Bug hunt of the bookings staff agenda (2026-12-19): a stale or second save refused, a failed save's message; what read clean, what was left
module: booking_agenda
---

## What was fixed?
- A second press of Save on a booking (or a form drawn before another screen, the manage page or the API changed it) wrote the form's old notes over the row: a booking cancelled with a reason lost "Cancelled: <reason>" from its notes. The form now carries `updated_at`; `pg_booking_agenda_form_stale()` refuses an older one with "The booking was changed meanwhile. Check it and save again." and shows the row as it is. A post without the field is not refused.
- A status write whose query failed (for example a note too long for its column) said "changed meanwhile" on every save. `pg_booking_agenda_write_error()` maps the error number: 1062 "Another booking has this time…", another number "The booking could not be saved.", none "changed meanwhile". A hold confirmed here says "could not be saved" when `pg_booking_confirm()` answers `error`.
- Tests: `tests/booking_agenda_test.php` (`test_booking_agenda_form_stale`, `test_booking_agenda_write_error`).

## What read clean?
- Rights: every reader goes through `pg_booking_agenda_user_scope()`; a role-3 staff member's posted `id` of another's booking ends on "Record not found.", a posted `staff_id` of another on "Choose a staff member."; the choice card forces their own staff row.
- CSRF: both POST branches call `validate_token_field()`; the agenda and the choice card are GET forms that write nothing.
- Periods: day, week and month across the clock changes of Europe/Berlin, Europe/Istanbul, America/Havana and America/Santiago (midnight skipped) give whole wall-clock days and the right previous/next dates; an invalid `date` is today; array parameters fall back.
- Status moves: a final status posts no status field and a posted one is refused; two screens cancelling at once meet the `WHERE status =` guard; an expired hold only cancels.
- New booking: a disabled service or staff member, a disabled account and a start no longer offered are refused before the INSERT; a taken start answers `taken`.
- Escaping: option labels are escaped before liveform (which prints them raw); the panel search draws its sub line with `.text()`; the list view's contact cell is escaped.

## What was left?
- Product question: a booking whose start is still ahead can be marked No-show or Done (Done announces `booking.completed`), and a booking already over can be cancelled, which mails the customer a cancellation. Should these moves wait for the start, or stop after the end?
- A double press of Create booking: the second post finds the start taken and says so while the first one made the booking.
- Unchecking the last status chip brings back the four default chips: no choice means the default.
- The list view prints the month whole (browser paging and search); a very busy month is one page load.

Related: docs/memory/ui/booking-agenda.md

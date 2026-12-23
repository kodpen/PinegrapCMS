---
name: booking-staff-leaves-hunt
description: Bug hunt of a business that takes bookings and loses one of its staff (2026-12-23): leave, taking over, the manage page, messages, reports; what it fixed, read clean and left
module: booking_agenda, booking_manage
---

## What was the area?
- One story: a clinic with three staff and five services is booked six weeks ahead; one of the staff takes a week off that holds bookings, is then switched off and deleted; their bookings are taken over, moved or cancelled, by staff and by customers.

## What did it fix? (PR #18938)
- A booking of a member whose panel account was deleted, or who was removed from the staff list, showed no staff name on the agenda, its Staff filter, the booking and the dashboard card: `pg_booking_agenda_staff_label()` says "Deleted user #N" or "Removed staff member"; the booking also says "Panel account deleted" / "switched off" (`pg_booking_agenda_staff_state()`). The API's `staff_name` is null there, not ''.
- An abandoned visitor's hold kept a gone member from being removed until its time had passed: a hold counts only while it lasts (`pg_booking_settings_ahead_where()`). The refusal no longer says "or move": Bookings has no move.
- Deleting an account said nothing of its bookings: Edit User's question and the Users list's notice count the ones ahead (`pg_user_left_behind()`).
- New days off or special hours over existing bookings saved without a word: the save warns with the member and the number (`pg_booking_settings_time_off_warnings()`); the bookings stand.
- Settings › Bookings, Staff: "N take bookings" counted deleted and disabled accounts, and "Add a staff member" offered disabled ones.
- Source read "link" for a booking made through a meeting link: "Meeting link".
- The manage page's label over the staff member read "İkinci değer" in Turkish (`lang('With')` is a flow box's second value): "Staff member", as in the mails.

## What read clean?
- A disabled or deleted account is offered nowhere: widget, meeting link, New booking, API, manage move; the confirm of a running hold reads the staff again.
- The manage page and the .ics of a gone member's booking: no name, right time and place, cancel works, no move offered.
- The reminder's, survey's and Workspace record's readers join the staff loosely and lose no booking.

## What was left?
- Nobody can take over a booking: neither the agenda nor the API changes its staff member, day or time, so a gone member's bookings can only be cancelled and made again. A new behaviour (is the customer told, what of a paid deposit): asked of the coordinator.
- A leave entered on the Workspace calendar over existing bookings gives no warning.
- Switching an account off on Edit User names no bookings ahead (only the deletion does).
- Not walked: a paid deposit through a gateway, a sent mail or text, a live Google or Outlook calendar.

Related: docs/memory/ui/booking-settings-gone-staff.md, docs/memory/commerce/booking-disabled-staff.md, docs/memory/workspace/gone-person-work.md

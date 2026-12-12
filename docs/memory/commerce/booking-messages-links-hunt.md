---
name: booking-messages-links-hunt
description: The bug hunt of booking messages, meeting links and bookings on the Workspace calendar (2026-12-12): what it fixed, what became an issue, what read clean
---

## What was the area?
- Left out by the visitor hunt (`booking-visitor-hunt.md`, #10799) and the panel screens' hunt (#10399): `includes/fn/booking_messages.php` (mails, SMS, .ics, reminders), `book_with.php` and `includes/fn/booking_links.php`, `includes/fn/booking_link_screen.php` and `workspace_meeting_link.php`, and the bookings on the staff member's Workspace calendar (`pg_booking_calendar_items()`, `ws_calsync_*` in `includes/workspace/calendar_sync.php`).

## What did it fix?
- A staff member whose account was disabled (left the business) kept a working meeting link and went on getting bookings: `pg_booking_link_bookable()` refuses `user_disabled_at` > 0, read by `pg_booking_link_staff_row()` ([[booking-link-code]]).
- A booking event the staff member deleted in Google or Outlook stayed deleted while the booking stood: `ws_calsync_deleted()` finds it and the sync writes it back with a bell line (`workspace/workspace-bookings.md`).

## What became an issue?
- #15171: the booking widget still offers a disabled staff account (`pg_booking_widget_data()`), the visitor side's file.
- #15172: the manage page does not show the meeting address of a link booking; a screen change.

## What read clean?
- Times: mails, SMS, the manage page and the link page give the site zone's wall clock (`pg_booking_message_times()`, DateTime in the zone) and name the zone; reminders count absolute hours, so a clock change moves no reminder; the link page's day and month windows step with `modify()`.
- Reminders: the claimed pass time, the nearest passed moment only, no reminder for a booking made or changed after its moment, the query's lower bound matching the pure rule; the SMS references per event, hours and move.
- The manage link: every mail draws it from the booking's id and end, the same token the confirm and the customer's move store; staff change only the status, so no other path leaves a stale token. A cancelled booking's mail carries none.
- The .ics: UTC times, one UID, SEQUENCE from the row, CANCELLED and TENTATIVE states, escaping and folding at 75 octets inside UTF-8, a meeting address with a space left out.
- The meeting link: the HMAC code and the one 404, deposit services left out, free times only from the engine, the hold and confirm with source `link`, the resent form sent to the done card, the meeting address cleaned when shown and only for source `link` and not cancelled.
- The Workspace calendar: confirmed bookings only, the reader's own calendar only, the refused move found only when the event is as the site wrote it, the bell row wired to its icon and link.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-meeting-link.md, docs/memory/workflow/bug-hunt.md

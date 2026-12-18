---
name: booking-links-hunt
description: The bug hunt of booking links (2026-12-18): the meeting link page, the manage page's move and cancel, the link screen and the agenda's helpers; what it fixed and what read clean
---

## What was the area?
- `book_with.php`, `booking_manage.php`, `includes/fn/booking_links.php`, `booking_link_screen.php`, `booking_manage.php`, `booking_agenda.php` and the engine they reach (`bookings.php`, `widgets_booking.php`). Read after the earlier hunts of the visitor side (`booking-visitor-hunt.md`) and of messages and links (`booking-messages-links-hunt.md`).

## What did it fix?
- A form sent from a window whose hold another window replaced booked the other window's time: the form now carries its time ([[booking-link-page]]).
- On the night the clock goes back, the repeated hour showed two buttons with the same label on the link, the manage page's move and the booking widget: `pg_booking_time_labels()` adds the zone's name for the hour (EDT, EST) to a label that comes twice ([[bookings-model]]).

## What read clean?
- The code, the one 404 and who can be booked; the services offered (deposit ones out); free days and times only from the engine with the member's bookings and Workspace events (leave and holidays are `ws_events` rows, read by the same scope rule as the Workspace calendar).
- Hold and confirm under the staff lock and the unique key, the lapsed hold booked again only while offered, the resent form sent to the done card.
- The busy windows of a day and a month (±1 day), the months list to the horizon (at least one day, Settings keeps 1–730), one site zone everywhere (`date_default_timezone_get()` from Settings, no per-user zone).
- The manage page: the own range taken out once, the move's overlap check without its own row under the lock, the cancel's UPDATE from the status read.
- The agenda's periods across a skipped midnight, its days by the site zone, yearly holidays in New booking (#10804 fixed).
- The link screen: the short address's target in the software folder, the live-link query, the meeting address kept on a public host.

Related: docs/memory/commerce/booking-meeting-link.md, docs/memory/workflow/bug-hunt.md

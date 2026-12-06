---
name: bug-hunt-areas-meeting-link
description: The bug hunt of the Workspace screen My meeting link (workspace_meeting_link.php, booking_link_screen.php), 2026-12-06, #13981: three faults fixed, what read clean
---

## What was hunted?
- The Workspace screen My meeting link: `workspace_meeting_link.php`, `includes/fn/booking_link_screen.php`, the meeting address in `includes/fn/booking_links.php` and the read route `includes/workspace/api_meeting_link.php`, with their tests.
- Not read again: `book_with.php` and the booking mails (hunted in #10361 and the bookings hunt).

## What was fixed? (#13981)
- A member whose services all take a deposit or are switched off saw the link, Copy and QR as working; `book_with.php` answers 404 then. Now a warning says no service is on the link (`pg_booking_link_screen_bookable()`); the API's `bookable` agrees.
- The meeting address took `http://192.168.1.1/`, `http://localhost/`, `http://intranet/` and `https://meet.google.com@other.example/`, then sent them to customers. `pg_booking_link_meeting_url_clean()` refuses them on save and when shown.
- `GET /workspace/meeting-link` gave a short address in the Recycle Bin (the file manager's helper was not loaded, so the bin filter was skipped); the screen and the route showed an expired or token short link as the member's. The lookup now reads only a working, named link.

## What read clean?
- The gate: only a switched-on booking staff row below role 3, everybody else 404; a member reaches only rows of their own code (the short link's target holds it).
- CSRF on all three forms (`validate_token_field()`), every printed value through `h()`, the QR carrying the link itself, the short links' own name and loop checks, Remove to the Recycle Bin.
- The meeting address read when shown for past bookings is decided (M9 in `commerce/booking-meeting-link.md`), no fault.

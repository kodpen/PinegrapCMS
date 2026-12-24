---
name: site-run-from-a-phone-hunt
description: Bug hunt of a shop run from a phone for a week (2026-12-23): orders, products, content, answers, Workspace, booking hours, campaign test, dropped connection; what was fixed, read clean and left
---

## How was it walked?
- Chromium at 390 x 844 and 844 x 390 with `isMobile` and `hasTouch`, taps only, on a sandbox filled by `tools/showcase/seed.php`. A script brought every control of about 45 screens, and of their dialogs, drawers and menus at 390 x 450 and 844 x 390, to the middle and asked whether the finger would hit it.
- No emulation raises a real keyboard: the keyboard of a field was read from `inputmode`.

## What was fixed?
- A price typed with the phone's own decimal key: `24,90` on an English panel became 2,490.00, a hundred times more, saved without a word (`24.90` on a Turkish one the same): `money-field-phone-decimal-key.md`.
- Days off and special hours (Site Settings › Bookings, a staff member): the calendar was cut to its column, so Saturday and the arrow to the next month showed only after a sideways swipe nothing pointed to: `pg-datepicker-drawer.md`.
- A customer's number could be found but not called: the phone boxes of Edit Contact carry "Call this number", the numbers of the Contacts list are links: `contact-call-number.md`.

## What read clean?
- Payment Received, Mark as shipped, the Cancel Order question, Print, the bell; Contacts found by a number written another way.
- Create Product: a 12-megapixel photo with an EXIF rotation arrives upright and scaled down, variants are created, a turn keeps what was typed.
- Edit Contact saved without a connection and after the session ended: "Not saved yet" keeps the text, Try again saves. A Workspace message after the session ended stays in its box.
- A channel message, an approval, a Board card's menu, the task drawer.
- A form submission's reply box, a comment's screen, a booking service and staff member added, Send a test of a campaign (up to the mail server, which a sandbox lacks).
- Text of a site page edited in place, upright and turned; the editor's Image dialog scrolls to OK.

## What was left, as issues?
- #19014: the order screen's phone numbers are plain text (`view_order.php`).
- #19015: "Add a staff member" saved with nobody chosen says saved and drops the hours.
- #19017: on a site page in Edit mode the pencils and the site toolbar lie over the editor's dialogs.

## What was not tried?
- A real phone, Safari, a HEIC file; two-step sign-in by touch (its code box was only read); the Page Design Studio; sending a campaign to a group; the week's reports beyond their controls.

Tests: `tests/money_mask_typed_test.php`, `tests/contact_call_test.php`, `tests/pg_datetime_drawer_test.php`.

Related: docs/memory/ui/phone-walk-2026-12-04.md, docs/memory/ui/tablet-hunt.md, docs/memory/ui/visitor-phone-hunt.md

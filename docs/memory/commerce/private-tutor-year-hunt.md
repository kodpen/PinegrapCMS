---
name: private-tutor-year-hunt
description: Bug hunt of a private tutor with two helpers over a school year (2026-12-28, #23053): a parent's bookings for two children, the changed meeting address; fixed, read clean, left
module: privacy_people, booking_manage, booking_link_screen
---

## Which story was walked?
- A private tutor with two helpers, who teaches at home, at the pupils' and online, for a school year. On a sandbox with the ERP: a mother with an account and two children (one address, a contact each), another family without an e-mail address, three calendars, a trial, a weekly lesson and an online lesson with a deposit. The seams between features were read, not each feature alone.

## What was fixed (#23053)?
- A child's booking made from the parent's account was the parent's in a personal data request: the child's export named no lesson. The name on the booking goes first ([[booking-retention]]).
- "My Bookings" and the booking's page read "Maths lesson" twice for two children; they name whom each is for, as the mails do ([[booking-message-names-person]]).
- "My meeting link": a changed meeting address said "saved" only, while the customers of the bookings ahead held the old one in their confirmation. The screen now says how many (`workspace/workspace-meeting-link-screen.md`).

## What read clean, tried?
- The deposits of two children's lessons: both orders carry the mother's contact and make one ERP account and two invoices in her name; the child stands as the billing name. Paid by transfer, the booking is confirmed.
- Edit Contact: each child's card lists their own bookings alone.
- A lesson moved by an assistant's card (values written by hand, no model): a free time is taken, a taken one refused, and a card laid before another move is refused as changed.

## What was only read?
- The reminder after a move (counted from the new time, once), the staff's bell on a customer's move or cancel, the cancel limit.

## What was left?
- Series, packs of lessons, a waiting list and a reminder at a fixed hour the evening before do not exist for bookings: missing features.
- The mother's own card lists no booking made for her children: it goes by the person.
- Nobody is sent a changed meeting address by itself; the API's write of it does not name the bookings.
- Two parents who share one child's bill: an invoice has one account; two invoices are written by hand.

## What was not walked?
- The trial from the contact form, the weekly lesson as Work Calendar visits, homework sent and handed back, hours to invoices and the late reminder, the second child's discount, downloads, the notes seen by a helper with narrow rights, an assistant that writes the month's bills. Earlier hunts hold them: `home-care-firm-hunt.md`, `language-school-hunt.md`, `music-school-hunt.md`, `law-office-hunt.md`, `practice-two-months-hunt.md`.
- "My Bookings" in a browser, a pupil in another time zone, real mail, SMS and payment.

Tests: `tests/other_persons_booking_test.php`, `tests/booking_message_person_test.php`, `tests/booking_link_screen_test.php`.

Related: docs/memory/core/family-shares-address-hunt.md, docs/memory/core/one-pays-another-comes-hunt.md, docs/memory/commerce/booking-move-hunt.md

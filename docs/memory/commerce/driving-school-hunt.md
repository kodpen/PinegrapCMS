---
name: driving-school-hunt
description: Bug hunt of a driving school (2026-12-24): lessons by appointment, a learner under age, the theory course, a colleague who takes over; what it fixed, what read clean, what was left
module: booking_agenda, booking_move
---

## Which story was walked?
- The Driving School template on two sandboxes, German with euro and Turkish with lira: five instructors, lessons of 50 and 100 minutes with a break of 10, offered every hour; a learner enrols and books on a phone, moves a lesson; the office books, hands over and cancels; the theory lessons and the certificate; a sibling enrols from the same e-mail address.

## What was fixed (#20250)?
- The office was offered other times than the customer: one service length apart (07:00, 07:50, 08:40) while the site offered every hour. 08:00 could not be booked by phone, and 08:40 took two of the site's hours. The site's times are offered beside the old ones (`ui/booking-agenda.md`), so in the API and the assistants too.
- A lesson could not be handed to a colleague at its own time when that time lay off the colleague's steps: the learner of an ill instructor had to come at another hour (`booking-move.md`).
- "An e-mail with the new time is on its way" after a move of which no e-mail was made, and no word to the staff who moved or cancelled: `booking-untold-customer.md`.

## What read clean?
- The widget, the manage page and the agenda at 390 px in both languages; an instructor's own day, week and booking; the bell line.
- The enrolment form: birth date, account, record page; the sibling gets a contact and a record of their own, not the first one's.
- Theory lessons in order, progress, completion, certificate.
- A deposit paid on arrival: the request, its order, the confirmation's e-mail, the hand-over; a later price keeps the amount agreed.
- Read in code: reminders are absolute hours, so a clock change moves none; prices in minor units; Europe/Berlin, Europe/Istanbul and Australia/Sydney in the tests.

## What does the product not have?
- A course of visits paid once and counted down, a longer visit, a car as a resource (`workflow/decisions-made-schema-105.md`); a lower price for the first lesson; a word to the colleague who takes a lesson over.
- A booking made by the office is not in the learner's account: no account is tied to it.

## What was not walked?
- Instalments, the refund of a rest, the invoice in a parent's name, a deposit paid by card, uploads and a signature, a quiz, places in an evening class, a sent e-mail or text.

Test: `tests/driving_school_hunt_test.php`.

Related: docs/memory/commerce/practice-two-months-hunt.md, docs/memory/commerce/booking-visitor-hunt.md

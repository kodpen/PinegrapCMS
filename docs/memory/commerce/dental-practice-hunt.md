---
name: dental-practice-hunt
description: Bug hunt of a small dental practice (2026-12-29): visits with a dentist and a chair, a treatment accepted in parts, instalments, a crown from the lab, the recall; fixed, clean, left
---

## Which story is walked?
- Two dentists, three chairs and a receptionist on a sandbox: from the check-up booked online to a treatment of several visits, its quote, deposit and instalments, a crown ordered from a lab, the recall after six months, and a patient who asks for their data and for erasure.

## What was fixed (PR #23156)?
- An erasure left the name in five places it said nothing of: lines of waybills, repeating expenses, notes of make entries, the notes of other people's bookings and of other contacts ("mother of …"). "Where the name may still stand" lists them now, each with its link ([[privacy-copied-texts]]).

## What read clean, run on the sandbox?
- Bookings: about 1,000 random bookings, moves and cancels over two dentists, three chairs and changing lengths: nobody and no chair twice at one time, each visit keeps one chair. A chair out of use takes its times away; a visit moves to another day. A dentist's own booking link at 390 px, two children under one address.
- Recall by group rules: a no-show is no visit, one booked by phone is left out, two children of one address too.
- Money: deposit, instalments, one paid twice, ten notes with one not paid, a crown returned and paid back, late fee with money on account. Statement, balance, Aging, reminder, My Invoices, held money and forecast agree, but for the line below.
- Lab: a purchase order received in part and to its invoice; a crown sent back does not open the order again, a new one is needed.
- Erasure of a patient with invoices, notes, a quote and bookings: the quote's link is stopped, coming visits are cancelled, the invoices stay without the name.
- Panel read as administrator, dentist (manager) and receptionist (user role, no bookings screen without being staff).

## What was left?
- An insurer's payment cannot be put on the patient's invoice: "does not belong to the selected account". It is taken as the patient's receipt with a description.
- Money given back and then owed again because the payment was taken back: Aging and the reminder do not show it (issue #23182).
- Not built: an instalment plan, a quote accepted in part, batch and use-by day, a job's profit, a visit longer than its service.
- Not walked: the booking widget on a page with a form of health questions, a sent text message, the recall campaign itself, Pinegrap AI, webhooks, a dentist who leaves ([[booking-staff-leaves-hunt]]).

Tests: `tests/privacy_copied_texts_test.php`.

Related: docs/memory/commerce/practice-two-months-hunt.md, docs/memory/designer/veterinary-clinic-hunt.md, docs/memory/commerce/booking-rooms-hunt.md

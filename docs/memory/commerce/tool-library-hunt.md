---
name: tool-library-hunt
description: Bug hunt of a tool and toy library that lends to its members (2026-12-28, PR #22951): the seams between membership, bookings with a deposit, the desk, the ERP's held deposit and one member's file and erasure
---

## Which story is walked?
- Three volunteers lend tools and toys for a quarter: a yearly membership bought online, a booking a tool with a deposit that comes back, a late return, a broken tool, the quarter's figures, one member's file and their erasure while a tool is still out.

## What was fixed?
- Erasing a person cancelled their coming booking without a word that its deposit was paid: the preview, the result and the notes of a privacy request name the order and that money is owed (`commerce/booking-retention.md`).
- Erasing a person who has the tool out, or whose late deposit awaits a refund, said nothing: both are under "Still to come" (`core/erased-public-addresses.md`).
- The personal data export left out receipts, payments, cheques and the deposit held for the person (`core/personal-data-export.md`).

## What was tried and is clean?
- A tool taken out of service refuses a new booking; with a second one the new booking, and an old one that is moved, take that. Bookings that stay keep the broken tool, and the booking settings warn of them.

## What was only read and found clean?
- Every way to cancel a booking frees its tool; the widget asks for the services of members' pages.
- Membership days taken back on a refund, a late renewal, the last day, the mails before the end, the membership job.
- The booking flow's waits, the staff bell, a changed address that moves its bookings.

## What was left?
- Not walked: part of a deposit kept against a late fee's invoice, a gift with a membership and goods in one order and its refund, the counter sale to a member, a data table or a form as the inventory, the desk's form on a phone, the quarter's reports.
- Known: a contact deleted by hand with open orders (issue #22804); a deposit order left open by a cancelled booking (issue #22845).

Related: docs/memory/commerce/rental-shop-hunt.md, docs/memory/commerce/tennis-club-year-hunt.md, docs/memory/commerce/booking-retention.md, docs/memory/core/erased-public-addresses.md, docs/memory/core/personal-data-export.md

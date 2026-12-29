---
name: safety-training-firm-hunt
description: Bug hunt of a firm that gives first-aid and work-safety training to other firms' employees (2026-12-28): places bought first and named later, the list in the room, certificates, the firm's papers
---

## Which story is walked?
- A firm buys twelve places on a day course and names its people later; the office checks who came on a phone; certificates; an invoice with the firm's own order number; a moved and a cancelled date; the return after two years; an employee's erasure.

## What was wrong and is fixed (#23041)?
- A name corrected with "Edit the answers" reached the ticket page and the door list, but the attendee's Submitted Form kept the old one and nobody was told: View Order's notice says it now (`order-line-answers-edit.md`).
- The refund e-mail of two places nobody came to said "We received the items you returned" (`order-returns-without-delivery.md`).

## What was read clean?
- Twelve places bought with two named, offline payment, tickets before the payment ("Awaiting Payment" at the door), the colleague's name on ticket and list.
- Door list at 390 px: Check in, Undo, the counts, the CSV. A full date, the waiting list, its e-mail and a private buyer taking the free place.
- A cancelled order; a moved date with "Notify the people who reserved"; "Move to another date" of one reservation; Duplicate of an event.
- The ERP invoice to the firm and its return invoice, both with the PO Number; My Account, View Order and Reorder at 390 px; a return by named ticket and its refund.
- An erasure is refused, with its reason, while an order of the buyer has no invoice yet.

## What is left?
- Left: the places of other people's orders in a personal data request (#23051).

## What does the software not have (no fault)?
- The buyer cannot name the people afterwards; staff open one screen per place.
- No attendance certificate for a class, and no check whether one is genuine (online courses have theirs).
- No reminder two years after the course by attendee; a flow waits 90 days at most.
- The invoice of an order is due on its own day, not at the end of the month.
- An attendee's record does not carry the event's date; the door CSV does not name the firm.
- One place of a line cannot be moved to another date alone.

## What was not walked?
- A card payment (no gateway on the sandbox); deleting a date with too few people (`event-changed-after-sale-hunt.md`).

Related: docs/memory/commerce/event-tickets-hunt.md, docs/memory/commerce/company-buys-hunt.md

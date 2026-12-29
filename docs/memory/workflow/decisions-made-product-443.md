---
name: decisions-made-product-443
description: Decisions made, product part 443 (2026-12-28): a flow run about somebody who is gone; an event date on an invoice line; a Look and locked layers; an opening balance's lines, their due date and split
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-442.md`.

## What of a flow run about somebody who is gone? (architect, 2026-12-28, #22828, #22829)
- A run started by somebody joining a channel is about that person: it ends by itself when the person leaves that channel or the account is closed. A run about a contact ends when the contact is gone. One function for both.
- It ends, not fails: one line in the run's history, and its maker is not told of a failure. A run already waiting ends at its next step. A merged contact's run follows the contact that stays.

## Does an invoice made from an order say which event date a line is for? (architect, 2026-12-28, #22818)
- Yes: the date goes into the line's description when the invoice is made, with the words the order's page uses, in the invoice's own language and within the e-document's length for a description. Invoices already made stay as they are.

## Does a Look on the Artifact Canvas recolour a locked layer? (architect, 2026-12-28, #22808)
- No: the lock holds here too (#22507), a locked layer keeps its colours and font, and the line after applying says how many locked layers were left.

## What else holds for the lines of an opening balance? (architect, 2026-12-28)
- A line always has a due date: where the person gives none, the line's own date is stored. A settlement names an invoice or an opening line, never both, checked in the one function that writes it.
- The lines are never rows of the invoices table: an old document must not come into sales, VAT or numbering.
- An opening already booked in one amount may be split into lines while no money covers it. An opening in another currency takes the day's rate; one booked at rate 1 is not changed by itself.

Related: docs/memory/core/contact-holders-flow-runs.md, docs/memory/erp/erp-till-opening-lock.md

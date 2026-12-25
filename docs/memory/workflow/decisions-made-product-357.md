---
name: decisions-made-product-357
description: Decisions made, product part 357 (2026-12-25, architect): Create Contact's three opt-in choices, a marketplace line's name, a timed entry's closing and cap, the migration file's order
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-356.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## What does Create Contact store when nobody touched the opt-in? (architect, 2026-12-25, #20450)
- Before: the switch "Opt-In Status" started off, and a contact saved untouched was stored as one that refused, while every other door where nobody was asked stores 0 with the mark (`core/new-contact-keeps-opt-out.md`).
- The switch becomes three choices: "Not asked yet" (chosen first), "Agreed", "Refused". Not asked yet writes 0 with `contacts.opt_in_unasked`, no consent row and no event; the other two are an answer staff recorded.
- An address that already refused stays refused whatever is chosen. Edit Contact keeps its switch; nobody is set back to "not asked". Contacts stored before are not changed: what was meant cannot be told.

## Which name does a marketplace order's line keep? (architect, 2026-12-25, #20468)
- The listing's name as the marketplace sent it, else the product's: that is the name the buyer saw (`decisions-made-product-353.md`).

## How do a closed sale and a kind's cap behave on a timed entry? (architect, 2026-12-25, under owner poll 508)
- The closing time binds the site, the storefront API and the waiting list's request; staff's Create Order stays free and says the sale is closed. A closed date reads "Closed", never "Full".
- A kind's most per date is counted from its sold pieces and refused in the same transaction as the places; a kind at its most reads "Full" while the others sell, and a cancel frees it (`plans/timed-entry-tickets-rules.md`).

## In which order do schema steps take the open version's migration file? (architect, 2026-12-25)
- One step holds the file at a time, marked in the agent channel. A step is built as a draft off the file's tip; once marked it merges development once and pushes once.
- No place is kept for a step that is not built: when the file comes free it goes to the step that said first it is whole. Before: fixed turn numbers, which left the file idle while a numbered step was unwritten.

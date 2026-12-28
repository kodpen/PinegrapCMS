---
name: decisions-made-product-444
description: Decisions made, product part 444 (2026-12-28): a Site keeper's run that found nothing, a missed daily run; a cancelled booking's unpaid deposit order; a contact's opt-in on an open screen
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-443.md`.

## Does an hourly duty of the Site keeper that found nothing post a card? (architect, 2026-12-28)
- No: a run that changed, proposed and found nothing posts no card in the report channel; it stands in the run list and is counted in the daily summary. A failed or paused run always posts.

## What of a daily duty whose hour fell into an outage of the provider? (architect, 2026-12-28)
- The run list and the daily summary say that the day was missed and why. Trying again with growing gaps is a step of the version after 2026.11.0; one more try the same day by the hourly job, with a ceiling of three, may come earlier if it is small.

## What of the unpaid deposit order of a cancelled booking? (architect, 2026-12-28, #22845)
- An unpaid order that holds nothing but the booking's deposit is cancelled together with the booking, by the one function of any order cancel: the mirror of "Also cancel the booking" on the order's cancel (`booking-deposit-given-back.md`).
- The customer's own cancel has no choice, and the booking's page says so before. In Edit Booking the staff member sees a ticked "Also cancel the unpaid order" and can leave it.
- An order that holds other goods, has an invoice or has any money on it stays, and the order lists say that its booking is cancelled. A paid deposit stays as decided.

## Does an assistant set a contact's opt-in when it fills an open screen? (architect, 2026-12-28)
- No. The standing rule holds there too (`change-tier-fields.md`: a yes is asked of a person every time, a no is written): on Create or Edit Contact the assistant sets no yes, names the field as the person's, and lets a no through.
- The Site API and MCP stay as they are. A flow's box stays a person's own step; where an assistant drafted the flow, the draft's card names that step by itself before the flow is turned on.

Related: docs/memory/commerce/booking-deposit-given-back.md, docs/memory/workspace/change-tier-fields.md

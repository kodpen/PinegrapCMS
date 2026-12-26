---
name: decisions-made-product-368
description: Decisions made, product part 368 (2026-12-25, architect), rules only: a form with a fee gives after its payment, a page that is no checkout, what an application and a card read of a named record
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-367.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## When does a form with a fee give what it gives? (architect, 2026-12-25)
- When its payment is recorded, as parts 340 and 344 say. While the record is unpaid the send writes the contact with its answers and its consent and nothing else: no membership or end date, no contact group, no key code, no folder, for the account and for the contact of a typed address alike.
- Recording the payment gives once, in the step that sets the paid mark, to the account and the contact the record holds, never to whoever is signed in then. A second message of the payment service gives nothing again.
- With double opt-in the group waits for the payment and for the click. The quiz rule is the one of the send; days count from the payment's day; a key code is made when it is given.
- A fee of 0 gives at once. A record staff complete or mark paid gives as after a payment. A payment that goes back takes nothing away by itself.
- What was given before the fix stays. The Submitted Forms list can show the records whose fee is owed.
- It lands before the release.

## Which page's settings does a checkout's submit get? (architect, 2026-12-25)
- Only those of a page that is a checkout now. A designed page that no longer carries the widget, a classic page whose type was changed, a page in the Recycle Bin and a draft give none of their settings; the submit gets the site's rule, as an order with no page does.
- The settings row stays, so putting the widget back keeps it. "Carries the widget" counts a shared component the page carries.
- The note on Payment methods lists the pages by asking the same function.

## What does an application read of a record a change names? (architect, 2026-12-25)
- Its name only with the scope that kind of record is read with, from one list beside the kinds; without it, kind and number. The proposal, its card as the API reads it, the decision and the undo ask the same list. The proposal itself is taken as before.
- The test walks every kind and every field that points at a record.

## Who reads the values of a card for a record not made yet? (architect, 2026-12-25)
- Whoever could open the record once made: the card asks the place it will lie in, a submission's form folder and the same for the other kinds that lie in a folder. The others read the card without values.

Related: docs/memory/workflow/decisions-made-product-366.md, docs/memory/designer/custom-form-payment.md

---
name: decisions-made-product-284
description: Decisions made, product part 284 (2026-12-22, architect): four record kinds join the Translations screen; the booking widget's e-mail sentence and manage link; an erasure and ERP log lines
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The parts before: `decisions-made-product-283.md`, `decisions-made-product-282.md`.
- Each entry applies a rule already decided to a place it did not name; the fix's own memory file holds the detail.

## Which record texts join the Translations screen? (architect, 2026-12-22, #17922)
- The rule that holds for products, product groups, attributes, offers and form records: every text a translated page draws can be translated. Four kinds were missing and join it, each with a group of its own on the screen: a bookable service (name, and its description where a page draws it), a shipping method (name, description), a mailing list's name on E-mail Preferences, a calendar event (name, description).
- Only what a visitor sees: a service or shipping method that is off and a list not offered in the preferences stay out.
- Events follow the rules of form records (`core/content-translation-record-save-jobs.md`, `decisions-made-product-38.md`): only events of calendars a translatable page shows, only events that have not ended; an ended event's uses are pruned as a deleted page's are, its translations stay in the store.
- "Translate on save" opens a job only when a signed-in user who may edit the record saves it. A visitor's reservation, booking or preference change never does.
- A schema change, if the store cannot carry the new kinds as it is, is asked of the owner first.

## What does the booking widget say after a booking? (architect, 2026-12-22, #17785)
- "We sent the details to your e-mail" is written only when the e-mail was queued; a site without a `booking_confirmed` profile, or a contact a commercial profile may not write to, does not read it.
- The link that changes the booking is always given on the confirmation, only to the visitor who completed it in that request; a reload or a cached answer never carries its token.
- A design template that places the booking widget brings a `booking_confirmed` profile that is on and not commercial. Installed sites get nothing added.

## What does an erasure do to ERP log lines? (architect, 2026-12-22, #17734)
- By the owner's decision of 2026-10-26 (`decisions-made-product.md`): the lines stay, the person leaves them. The account's title in its audit lines becomes the replaced title, personal keys of `detail` are replaced; rows, time, actor, event, number and amount do not change.
- A log sentence that carries the recipient's e-mail address (the reconciliation letter's) loses the address too, and the titles the account carried earlier go where its own audit lines name them.
- Not reached, and said so on the erase screen's summary: notes typed by hand, and lines a second account with the same title may own.

Related: docs/memory/core/content-translation-uses.md, docs/memory/commerce/booking-messages.md, docs/memory/erp/erp-audit-trail.md

---
name: offer-screens-hunt
description: Bug hunts of the offer screens (2026-12-06, 2026-12-12, 2026-12-21): All Offers, the offer editor, duplicate; what each fixed, what read clean, what was left
---

## Which area and files?
- All Offers (`view_offers.php`, quick edit through `includes/fn/offer_list_edit.php`), the offer editor (`edit_offer.php`, `edit_offer_f.php`: load, validate, save, delete, key codes, toggle), `duplicate_offer.php`, `add_offer.php`. Test `tests/offer_screens_test.php`.
- The External API side was hunted apart (`api/api-offers-hunt.md`, `api/store-lookups-offers-api-hunt.md`).

## What was fixed (2026-12-06)?
- The days an offer has left (`_pg_offer_days_left()`) read one day too many across the autumn clock change: both dates are now read as UTC midnights.
- The tier ladder (`offer_conditions` row `tiers`) went on load to the first "Discount on the order" row, even one in an amount; `_pg_offer_actions_with_tiers()` now gives it to the first percent order discount.

## What did the screen hunt of 2026-12-12 fix?
- "The customer is new" labelled its days box "at least … days"; it now reads "in the last" (`inTheLast`, Turkish "son").
- The tier button read "+ + tier"; the label is now "Add tier".
- The editor's summary passed `groupLabel` straight to `Array.map()`: every group but the first was named by its whole path. Each is now named short.

## What did the hunt of 2026-12-21 find?
- Nothing to fix. Opened at 1440 and 390 px, light and dark: no offers at all, an expired offer, a 50-character code with no spaces, a 255-character message with no spaces, a Turkish code with dashes, one offer with all seven condition kinds and every result kind (tiered and flat order discount, product, group, cheapest, gift, shipping), its duplicate saved, and a duplicate of that duplicate. No PHP warning, no console error, no sideways page scroll.
- A duplicate and a duplicate of the duplicate load equal to the source (`_pg_offer_load()` with id, code and row ids left out).
- At 1440 px the list table is wider than the screen (the Flow chips of a big offer), so the sticky Action column covers the right end of the Status badge until the table is scrolled. That is the shared list driver's sticky column, not an offer fault.

## What read clean?
- Dates: an open-ended offer keeps a start on or before today; a later start saves as a range to the open end date and reads open-ended once started; list, editor and checkout agree on Active, Planned, Expired.
- Save: a shared rule or result row is copied, never edited; a changed code takes its key codes along unless another offer keeps the old code; the key code clash check on a new code; amounts and counts held to the INT limit; whole percentages only; every server refusal has a place on the screen or a `maxlength` that stops it first.
- Quick edit goes through the editor's validate and save; its length check counts characters (`mb_strlen`), as the editor does. The toggle, delete and unused-record clean-up.
- 2026-12-12: chip counts and focus after the toggle, the refused save, the Options card, checkout's `validate_offer()` against what the editor saves.

## What was left?
- On a phone, a list row's Action label sits under its icons: `backend.src.css` leaves Offers out of the card rule on purpose ("its look waits for the owner").
- After a quick edit of the code or How, the Flow cell's hover sentence keeps the old trigger until a reload.
- Delete key codes removes every key code of the offer's code, also one another offer shares; deleting an offer leaves its key codes. No fault claimed without a decision.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/offer-order-discount-ladder.md

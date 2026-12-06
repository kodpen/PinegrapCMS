---
name: bug-hunt-areas-offer-screens
description: Bug hunt of the offer screens (2026-12-06): All Offers, the offer editor, duplicate; days left across a clock change and the tier ladder on the wrong order discount fixed
---

## Which area and files?
- All Offers (`view_offers.php`, its quick edit through `includes/fn/offer_list_edit.php`), the offer editor (`edit_offer.php`, `edit_offer_f.php`: load, validate, save, delete, key codes, toggle), `duplicate_offer.php`, `add_offer.php`. Test `tests/offer_screens_test.php` (new).
- Hunted in the PR `[iş] Bug hunt: offer screens`. The External API side was hunted before (`bug-hunt-areas-api-offers.md`, `bug-hunt-areas-store-lookups-offers-api.md`).

## What was fixed?
- The days an offer has left (`_pg_offer_days_left()`, the dashboard's offer card and widget) read one day too many when the range crossed the autumn clock change, in a site zone with summer time: seconds divided by 86400 and rounded up. Both dates are now read as UTC midnights.
- The tier ladder (`offer_conditions` row `tiers`) was handed on load to the first "Discount on the order" row, even one in an amount. Checkout reads the ladder only for a percentage, so the editor showed the ladder on the amount row, the percent row read as a flat rate, and the next save dropped the ladder. `_pg_offer_actions_with_tiers()` now gives it to the first percent order discount, in the editor and in the dashboard sentences (`_pg_offer_sentences()`).

## What read clean?
- Dates: an open-ended offer keeps a start on or before today, a later start saves as a range to the open end date and reads as open-ended once started; the list, the editor and checkout agree on Active, Planned, Expired.
- Duplicate: nothing is written until saved; the code and the row ids are dropped, so the copy never edits the source's rule or result rows.
- Save: a rule or result row another offer uses is copied, never edited; a changed code takes its key codes along unless another offer still has the old code; the key code clash check on a new code; amounts and counts held to the INT limit; whole percentages only.
- Quick edit on All Offers goes through the editor's own validate and save, with the same key code check; the toggle, the delete and the unused-record clean-up.

## What was left?
- Delete key codes on the editor removes every key code of the offer's code, also when another offer shares that code; the editor counts them by code too, so it reads as meant.
- Deleting an offer leaves its key codes in place; no fault was claimed without a decision.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/offer-order-discount-ladder.md

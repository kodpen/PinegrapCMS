---
name: account-form-hunt
description: Bug hunt of the Create Account and Edit Account screens (2026-12-18, PR #16175): the five faults fixed, what read clean, what was left
---

## What was fixed?
- Credit limit: twenty digits read as a float and were saved as a random integer; refused with "The amount is too large." (`erp_account_amount_fits()`).
- Opening Balance: a figure past an integer of kurus, or whose home-currency figure at the opening rate would not fit, wrote a random amount on the ledger row; refused on the Amount field (`erp_account_opening_refusal()`).
- A Turkish card's state (typed before the country was switched, or held by an older card whose state box the form hides) was dropped; it now fills an empty Province, as the API and CSV import do.
- A card without a country: Save wrote the first country of the list onto it; the Country select now keeps "—" (`ui/erp-account-shared-form.md`).
- The opening Amount box (15 characters) and the Credit limit box (20) could not hold the largest figure the save takes; both now take `erp_account_amount_box_width()`.

## What read clean?
- Access: the read-only accountant is refused on Create Account and on every Edit Account post (`validate_erp_access()`), and reads the card inside a disabled fieldset.
- Array posts (`pg_request_single_values()`), the not-found guard, the currency lock once there are movements, the period lock and missing exchange rate before the card is saved, the contact "already linked" refusal and the GET prefill from a contact or order.
- Field widths against `erp_accounts` columns, the TR person name, postcode and VKN/TCKN checks, the e-mail checks, the days checks, the tax number "already belongs" check.
- Both screens at 1440 and 390 px, light and dark: empty, a failed save with every refusal, the 255-character name, a card with movements and a credit limit, a form filled from a contact. No PHP notice, no console error.
- The statement's heading sort is the recorded rule for ledger tables (`erp-list-edit-screen-pattern.md`), not a fault.

## What was left?
- When the opening balance is refused after the card is saved (a race on the lock), the screen goes to Edit Account without the "was created" activity line or the VIES notice.
- On Edit Account the contact relink is written before `erp_account_save()`; a failed save keeps the new link.

---
name: erp-edoc-account-sync-hunt
description: Bug hunt of ERP › Account sync: no empty side aligned over the other, an unread write said, one send per account; what read clean and what is left
---

## What does a field-by-field alignment refuse?
- A side that holds nothing is never written over the other (`erp_edoc_account_empty_source_refusal()`): on the pair's screen its radio is disabled with the reason, and `erp_edoc_account_align()` refuses a posted choice the same way.
- Before, "Use the provider value" on a field the card left empty blanked the ERP account (its tax number too, with the e-Invoice answer reset), and "Use the ERP value" on an empty ERP field cleared the card. The switches (taxpayer type, status, kind) always hold a value and are not affected.

## What does the screen say when the provider took a change but its card could not be read back?
- A warning: the card could not be read back to check it, read it again. `erp_edoc_account_align()` returns `unchecked`. Before, the screen said only "N field(s) written" and the pair stayed under Different with the old values.

## Can one account be sent to the provider twice?
- No. `erp_edoc_account_push()` holds a database lock per account (`GET_LOCK`, the database in its name) around the send (`erp_edoc_account_push_now()`); a second click or tab meanwhile is refused with "This account is being sent already". Before, a second request passed every check while the provider answered and opened a second card.
- When the new card cannot be linked here, the send fails with the card's id instead of reporting success.

## What does a bulk set-aside say when the accounts' marks were not saved?
- It names the failure ("The choice could not be saved."). The marks live in one settings save; before, a failed save counted none and said nothing.

## What read clean?
- Tax number matching: `erp_edoc_account_tax_key()` keeps leading zeros and letters, VKN (10) and TCKN (11) never meet, the final-consumer number and repeated digits are unusable, foreign ids match without separators.
- Auto-link: one active card, one account, the account with no card, never the walk-in account; a card unlinked by hand stays unlinked. Taking a card in links the single account with its number instead of a second account, and refuses when several carry it.
- Rights and CSRF: both screens pass `validate_erp_access()` (the read-only accountant's POST is refused there) and `validate_token_field()`; forms are hidden for the read-only accountant. No ledger is written, so the period lock does not apply.
- ERP accounts are never deleted, so a link to a missing account ("Account missing") is reached only by data from outside.

## What is left?
- "Only in the ERP" reads at most 5,000 accounts with a tax number before it filters them; a larger store does not see the rest.
- An account number written with a country prefix (`TR1234567890`) does not match a card's `1234567890`.
- A manual link (`erp_edoc_account_link()`) checks then writes without a lock; two links at the same moment could give one account two cards.
- At 390 px the pair's comparison table scrolls sideways inside its card, and the Which is right column with the choices starts off the screen; the rows grow tall around it. Seen on the sandbox, 2026-12-17; a layout of its own for phones is left.

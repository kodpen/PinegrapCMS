---
name: whatsapp-offer-codes-hunt
description: Bug hunt of WhatsApp template offer codes (2026-12-18): ended offer sent, renamed offer code, long shared code in a copy-code button (also after a rename), deleted queued row's key; read clean, left
module: whatsapp_offer
---

## What was fixed?
- An offer past its end date was still sent: `pg_whatsapp_offer_enabled()` asked only the status, so the customer got a code the cart refuses (the cart wants `CURRENT_DATE() <= offers.end_date`). Now `pg_whatsapp_offer_usable()` (pure) also wants the end date today or later; the enqueue says "missing, switched off or over" and the template screen marks the offer "(over)".
- Changing an offer's code on the offer screen moved its key codes but not the WhatsApp templates naming it: every message of those templates was refused as carrying a missing offer. `edit_offer_f.php` now calls `pg_whatsapp_offer_rename()` (pure part `pg_whatsapp_offer_renamed()`, matched without case and trailing spaces) in the same branch.
- A shared code is the offer's own, up to 50 characters with spaces; in a copy-code button Meta refuses the send of more than 20, so every message failed. `pg_whatsapp_offer_check()` now refuses a shared code that is not 1–20 of `A-Za-z0-9_-` when the template has a copy-code button (on Save draft and Save offer code). A key (10 letters) always fits.
- Delete on Communication › Sends of a WhatsApp row still queued left its single-use key switched on: a working code nobody got. `pg_messages_sends_whatsapp_delete()` now disables it; a sent or uncertain row's key keeps working.

## What read clean?
- Key made once per message: a duplicate reference returns the queued row before a key is made, a failed insert (also ER_DUP_ENTRY in a race) disables the key, Retry sends the stored payload with the same code and refuses a failed row holding a key.
- Body variable and copy-code button get the same code: `pg_whatsapp_offer_fill()` fills every placeholder with one code.
- A failed or expired row disables its key at the run (expired rows end as failed).
- Validity: today + days in PHP's (site) time zone, and the cart compares with `CURRENT_DATE()` in the connection's zone set to PHP's offset; the last day is valid. "Valid for (days after sending)" counts from queueing, which is the send for all three senders (no delayed send).
- Case at the cart: `key_codes.code` is compared by a case-insensitive collation; keys are upper case anyway.
- No WhatsApp campaign exists: each sender queues one recipient per call, so one key per message.
- Turkish text of the offer card: every string goes through `lang()` and resolves (`check_lang.php`).

## What came after the rename fix (#16577)?
- Renaming the offer to a long or spaced code slipped past the copy-code rule: the template took the bad code, its screen showed nothing on load, and every message was queued to fail at Meta.
- Now one pure rule, `pg_whatsapp_offer_copy_refused()` (fit: `pg_whatsapp_offer_copy_fits()`), serves the template check, the send and the rename. `pg_whatsapp_offer_code_for_send()` gets the send's components and refuses such a code before a row is queued, naming it; a template saved before the check is caught the same way.
- The offer card shows it as soon as the template opens. The rename stands (the code serves the cart); the offer editor's save and the list's in-place edit warn naming the templates (`pg_whatsapp_offer_rename_unfit()`).

## What was left?
- A key's expiration is not cut at the offer's end date; the key stops at the cart when the offer ends.

Related: docs/memory/platform/whatsapp-offer-codes.md, docs/memory/platform/whatsapp-template-hunt.md

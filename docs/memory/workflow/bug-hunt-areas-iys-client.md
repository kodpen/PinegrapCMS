---
name: bug-hunt-areas-iys-client
description: The bug hunt in the İYS client and its account fields (2026-12-10): what was fixed, what was read clean, what is left
---

## Which area was it?
- `includes/iys/client.php` (account, dry run, daily push and pull of e-mail and SMS answers) and `includes/iys/settings.php` (the account's fields on İYS's page of Connections), with `tests/iys_test.php`, `iys_sms_channel_test.php`, `iys_card_text_test.php`.

## What was fixed?
- A save pointed at another İYS code or environment posted a brand of the old select, İYS refused it as not listed, and the select offered no new brand: the account could not be saved (`platform/iys-settings-card.md`, `brand_stale`).
- Such a save that İYS could not be asked about kept the old brand list, so no later save checked the brand again; the list is now dropped.
- A 404 on the consents path (wrong İYS code or brand of an unchecked account) counted as that row's refusal, so every row was passed over and lost; it now stops the run (`platform/iys-client.md`).
- An İYS change older than the contact's own latest answer here was applied after the newer answer was pushed: a person who refused through İYS and opted in again here the same day was opted out (e-mail) or marked refused (SMS). Now passed over (`pg_iys_change_outdated()`).

## What was read and found clean?
- Push order, cursor and stop handling; dry run keeps the cursor; the token asked once per run; the changes paging (empty page ends, other channels' pages do not); the e-mail and MESAJ readers; number variants and the checkout-phone path; the card's decide, refusal, forget and disable paths, cursor reset and job switch; notices escape İYS's error text.

## What is left?
- The İYS API shapes (field names, `after` on the last page, `consentDate` format) are still unverified without an account (`platform/sms-and-iys-rules.md`).
- The first pull of a new account reads İYS's changes from the start: a refusal older than every answer here that has no consent row (a DEFAULT-1 contact) still opts the contact out, as before.

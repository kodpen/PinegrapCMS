---
name: account-address-by-link
description: While accounts are not disclosed a member's new e-mail address waits for the link mailed to it: who asks, what the page says, what the link's button writes, when the address counts as proven
module: account_address_link
---

## When does a change of address wait for a link?
- While `pg_email_confirmation_on()` (`account-existence-doors.md`) and the member is not staff: `pg_account_address_waits()`. Asked by `email_preferences.php` (the page My Account leads to) and `affiliate_sign_up_form.php`. The account's own address in another letter case is written at once.
- With the setting off both write the address at once and say that a taken one is in use.

## What does the member see?
- "We sent a link to the new address." for every address. The rest of the form is saved with the address the account has. The affiliate form says it on its confirmation page or in the widget's message, never in its e-mails.
- The address is looked up after the answer went out (`pg_account_address_send()`): a free one gets two links, one with an account the note that somebody tried. One e-mail an hour an address, ten new addresses a day an account; neither limit is told.

## What does the link do?
- `confirm_account_address.php`: opening changes nothing, the button does (`pg_account_address_confirm()`): the account, a username that was the old address, the member's contact (with a proven old address those of the same person too), bookings and waiting mail. Then `pg_account_address_changed()`: the old address is told and other sessions end at this moment, not at the request.
- The newest request of an account replaces its earlier one. It is dead when the account's address changed since or another account took the new one.
- The new address counts as proven only when the button is pressed in the member's own session. Elsewhere the press shows who reads the mailbox, not that the account is theirs; the address waits for its proof and the member signs in anew.

## Where does the request wait?
- `email_confirmations`, kind `address`, `user_id` the account (`sign-up-by-link.md`).

Tests: `tests/account_address_link_test.php`.

Related: docs/memory/core/old-address-told.md, docs/memory/core/account-email-proven.md, docs/memory/core/sign-up-by-link.md

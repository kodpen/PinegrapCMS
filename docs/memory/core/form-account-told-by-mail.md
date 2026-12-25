---
name: form-account-told-by-mail
description: Two e-mails a form with Enable Auto-Registration sends the typed address: the new account's set password link, or "sign in and send the form again" for a known address
module: form_account_mails
---

## How does the sender of a form learn about the account it opened, or the one they already have?
- By e-mail to the typed address alone. The form's message, redirect and status are the same for a new and a known address (#20628). Before, a new visitor who read a form message never got the set password link, and a member who sent the form signed out was not told why the folder stayed shut.
- Both are account mails, not advertising: they go also to a contact who refused newsletters, in the language of the visitor's page (`pg_site_lang(…, true)`), from the site's name and address.
- The code is `includes/fn/form_account_mails.php`, loaded where a form is sent, marked paid or opened by staff. `functions.php` does not load it: no other request needs it (docs/memory/platform/request-memory-limit.md).

## When does a new account get an e-mail of its own?
- `pg_form_account_tell_new()`: when nothing the visitor gets carries the link. `pg_form_account_link_carried()` alone answers that: the form's copy, or the next page. It is the "New Account" e-mail of kiosk mode (`pg_form_account_link_mail()`).
- A next page carries it when it is a Custom Form Confirmation, a Form Item View of the same form (an own layout file must print it), or a designed page with a Form Item View widget of the same form that has the "Set your password" button. A plain page, a form message and a quiz not passed do not.
- Never a second one with the link: the session's note keeps `own_mail`, and a copy sent after the payment then says "The link to set your password is in the e-mail we sent you."
- `own_mail` is not `link_mailed`: that one is kiosk mode's, and the pages read it to leave the link out.

## When is a known address told "Sign in and send the form again"?
- `pg_form_account_tell_known()`: the visitor is signed out, no fee is owed, and `pg_form_account_left_out()` finds something the account does not have: the private folder (or a later end of its access), or a membership. In kiosk mode too.
- Not for a disabled account, a folder in the Recycle Bin, or a member on a form that grants a membership (it refuses them signed in).
- The e-mail names nothing the visitor typed; its link is the sign-in page with the form's page as `send_to`.

## What about a form with a fee, sent signed out with a known address?
- A payment proves no more than the typed address: nothing is given by itself. `pg_form_account_fee_waits()` reads from the paid record whether something waits.
- When it is marked paid, `pg_form_account_tell_paid()` mails the payer "Your form is paid", in the order's language. The administrator's copy and the "Access" line on Edit Submitted Form ask staff to give it by hand; the line goes once the account has it.

## How often?
- Once an hour for one account: `pg_form_account_known_turn()` holds by the account's id, so another spelling of the address, browser or IP shares it. `waf_rate_hold()` keeps the full hour, `waf_rate_record()` lets one of two simultaneous forms through. No table, no e-mail. A form that gives nothing does not use the turn up.

## Why are they sent after the answer?
- `pg_form_account_after_answer()`: how long the answer takes must not tell which e-mail went. Without `fastcgi_finish_request()` (not PHP-FPM) the visitor still waits for the sending; the mail queue keeps that short.

Tests: `tests/form_account_test.php`, `tests/helpers/form_account_known_run.php`. Related: docs/memory/core/form-account-shared-device.md, docs/memory/core/auto-registration-set-password-link.md

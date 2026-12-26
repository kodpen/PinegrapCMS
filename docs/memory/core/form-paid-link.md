---
name: form-paid-link
description: The signed link in the payer's e-mail of a paid form sent signed out with a known address: who may use it, what it gives, once, and what staff read meanwhile
module: form_paid_link, form_account_mails
---

## Who gets the membership and folder of a paid form sent signed out with a known address?
- The account of that address, once its owner opens the link in the e-mail "Your form is paid" signed in and presses "Open it for my account" (architect, 2026-12-25). The decision: docs/memory/workflow/decisions-made-product-366.md.
- The group, the key code and the volunteer application are given at the payment, as for anybody. The membership waits too: it belongs on the account's contact, not on the contact the form made.

## Where does it wait?
- In `forms.gives_waiting`: `pg_form_gives_for_account()` leaves membership and folder in it with `for_account`. No column of its own.

## What is the link?
- `open_paid_form.php?f=<form id>&s=<HMAC>`: over the form, its `paid_at` and the record's address, with the site's own `ENCRYPTION_KEY`. It has no expiry; a payment recorded anew or a changed address makes it void.
- A site without a key of its own sends no link: the e-mail then asks the payer to write to the site, and staff give it by hand.
- Opening shows a page and gives nothing (mail scanners open links); the button, a POST with the form token, gives.

## Who is refused?
- Signed out: asked to sign in, and brought back to the link. A session only a form opened, or staff's "log in as", is no proof: asked to sign out and in again.
- Everything else gets one sentence that names no reason: another account, a changed signature, a deleted record, a fee not paid, cancelled or refunded in full, or one whose order had Take Back Payment Received (`pg_form_payment_taken_back_sql()`; `forms.paid_at` stays then). Recorded again, the same link gives. `pg_form_paid_link_state()` alone decides.

## How is it given once?
- `pg_form_paid_link_give()`: one UPDATE writes the account to `forms.user_id` while it is 0 and the fee still paid; the request that changed the row gives, with the same writers as a payment, then empties the column. Opened again it says that the account was already given it. A folder left behind is not given: the page asks to write to the site, and staff read why (docs/memory/designer/custom-form-fee-gives.md).
- Days count from the day the link is used, and the e-mail and the page say so before (`pg_form_gives_has_days()`).

## Is opening it a yes to a mailing list?
- No. The contact joins the site's members group alone, with its e-mail opt-in as it stood, and nothing is mailed; also when that group is a mailing list or the form's own list. The yes is written by the press on the list's own link (docs/memory/core/double-opt-in-yes-at-confirmation.md).

## What if staff gave it by hand meanwhile?
- That uses the link up, also once the access has ended (architect, 2026-12-25): `pg_form_account_given_since()`, an end date on the account's folder row or membership at least as late as the payment's day plus the paid days. Folder and membership each by itself; the link still gives the other one.
- Two cases leave the link alive, and are no fault: fewer days given by hand, and an access given and taken away again. The buyer then still gets what was paid for. The screens that give access by hand have no hook for it.

## What do staff read?
- Their copy and "Access" on Edit Submitted Form: the day it was paid, that it waits for the sender's sign-in, and that it may be given by hand; after that, that the account was given it and the link gives nothing more. The line goes once the link was used.
- When no account has the address any more, or the giving broke off, they read that the sender did not get it (`pg_form_account_gift_missing()`).

Tests: `tests/form_paid_link_test.php`, `tests/form_account_test.php`.
Related: docs/memory/designer/custom-form-fee-gives.md, docs/memory/core/form-account-told-by-mail.md

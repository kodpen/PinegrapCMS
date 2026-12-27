---
name: form-record-says-no-account
description: With "Do not say whether an address has an account" on, a form's record tells nobody whether its address had an account: stored without one, given to it by the link of its e-mail, once
module: form_record_account
---

## Whose is a form's record while the setting is on?
- A form's record tells nobody whether its address had an account: `custom_form.php` stores it without the account it opens (`$record_user_id`), so every reader of `forms.user_id` finds the same for every address: lists, item views, the Forms screens, the API, a webhook, a flow. No reader has a rule of its own.
- A form a signed-in visitor sends for another address keeps that visitor, for both kinds.
- The records an order's products make: the same for a guest's order (`record_user_id` of `pg_order_complete_lines()`). The order itself keeps its account.

## When does it become the account's?
- From the set password link in the e-mail of that account's opening, once that link has set the password (`pg_form_record_link_open()` in `set_password.php`). `pg_form_record_link_keep()` stores the hash of that link's own token with the record ids: `email_confirmations`, kind `form_record`, 24 hours. The link's address does not change, so designed pages and layouts need nothing.
- Once, and only for its own records. A used, expired or other link, "Forgot password", a provider's sign-in, or a record that has another account by then gives nothing and says nothing.
- From then on the member is the record's owner everywhere, and follows its public threads (`pg_record_sender_follow()`).
- The e-mail to an address that had an account carries no such link. An account never confirmed and removed leaves its record without a name.

## What about a form with a fee?
- What it gives (folder, membership) goes at the payment to the account the form opened: `forms.gives_waiting` holds it as `account`, and the record still names nobody.
- A guest's order joins the account of its address, its records do not: staff give them on Edit Submitted Form (`record-given-to-an-account.md`).
- An address with an account keeps the paid link (`form_paid_link.php`), a writer of its own: it asks for the sign-in and gives the record with the gift.

## Does a rule that counts at the send tell the two apart?
- "Already submitted" and "one per submitter" count by the signed-in account; a visitor who is not signed in is counted for neither kind.
- An offer "for new contacts" asks the contacts of the address, not its account.

Tests: `tests/form_record_account_test.php`, `tests/account_opening_test.php`.

Related: docs/memory/core/account-existence-doors.md, docs/memory/core/account-opening-one-answer.md, docs/memory/core/account-address-by-link.md

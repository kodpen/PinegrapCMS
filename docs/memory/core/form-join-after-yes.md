---
name: form-join-after-yes
description: A single opt-in form writes the sign-up's yes (contacts.opt_in, the list's opt_in row) before the contact joins the group, so the commercial "joined a contact group" mail is made
module: form_gives
---

## Why did a single opt-in sign-up get no welcome mail?
- A commercial "joined a contact group" campaign profile reads `contacts.opt_in` and the list's `opt_in` row at the moment the join is announced (`create_auto_email_campaigns()`), and the join is announced once. The yes stood after the group loop of `pg_form_contact_part()`, so a contact whose e-mail was off joined at 0 and nothing made the mail later (#21037).
- Met by a form with a fee (the contact is made at the send, the group comes with the payment) and by a signed-in member whose e-mail was off.

## What is the order now?
- The sign-up's yes first, then the group loop with its announcements. With double opt-in the press does the same (`pg_fs_confirm()`).
- One join is one mail: a payment recorded twice (`forms.paid_at` guard, `gives_waiting` emptied) or a form sent again announces no second join.

## Whose refusal stands?
- A form that asked the opt-in question and got no yes writes neither `contacts.opt_in` nor the list's `opt_in` row; the contact joins the group and gets only transactional mails.
- With a fee, a refusal in `consent_log` newer than the send, keeps the payment from writing a yes (`pg_form_gives_paid()`): one on the form's contact always, one given elsewhere for the address (`person_token`) only when its address was proven (`pg_email_refused_since()`).
- Proven is every source but `signup`, `checkout`, `form` and `account_unproven`; those count when the row's account has confirmed this address (`pg_email_address_proven_by()`), so a guest's does not. `pg_email_refusal_counts()` holds the rule; a mailed double opt-in link asks it too (`pg_fs_refused_since()`).
- `pg_marketing_refused_before()` (a new contact, an import, a yes for an unproven address) reads every refusal of the address: there it only holds a yes back.
- What staff, the Site API or an assistant types in for a customer, and the payer's signed link, write no yes.

## Tests?
- `tests/double_opt_in_doors_test.php` (the "single opt-in" cases: "joined 6 at 1" is the join with the opt-in the mail reads), `tests/form_gives_paid_test.php`.

Related: docs/memory/core/form-single-opt-in-resubscribe.md, docs/memory/core/double-opt-in-yes-at-confirmation.md, docs/memory/designer/custom-form-fee-gives.md

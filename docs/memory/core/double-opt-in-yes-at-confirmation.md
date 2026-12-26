---
name: double-opt-in-yes-at-confirmation
description: With double opt-in a form writes the yes to marketing e-mail only at the press on confirm_subscription.php: the contact's start, the form's opt-in question, a later refusal
module: form_gives, form_subscription, form_finish
---

## When does a form with double opt-in write the yes to marketing e-mail?
- With double opt-in on, a form writes the person's yes to marketing e-mail only when they press the button on `confirm_subscription.php`. Owner (2026-12-24): `workflow/decisions-made-product-330.md`.

## How does a new contact of such a form start?
- As that of a form without a list: `opt_in` 0 with the mark `opt_in_unasked`; an address that refused keeps its refusal, 0 without the mark (`new-contact-keeps-opt-out.md`).
- `pg_form_contact_part()` (`includes/fn/form_gives.php`) hands `$sign_up_group_id`, 0 with double opt-in, to `pg_cf_new_contact_opt_in_sql()` and `pg_cf_new_contact_keep_opt_out()`. Every door passes there: a form sent in one go (classic, designed, in a pop-up), one saved for later, a fee's payment, auto-registration, and a submission staff, an application or an assistant make for a customer (never a list's yes).

## What happens to the form's own opt-in question?
- A yes stays in the submission and is not written to the contact at the send; the link is mailed and its press writes it. A no is written at once, with its `refused` row, and mails no link.
- A field the visitor does not see (office use only, a hidden input) is no answer: its value waits for the press too. What staff fill in on the form in edit mode is written at once.
- `pg_fs_opt_in_waits()` decides, in `custom_form.php` and `pg_form_finish_give()`; `opt_in_waits` tells `pg_form_contact_part()` that the visitor said yes, and is kept for a fee's payment.
- The yes does not hang on a quiz's result (architect, 2026-12-26), the group does: a yes on a quiz that was not passed is mailed a link without a group (`g=0`, `pg_fs_ask_yes_alone()`), whose press writes the marketing yes alone. With a fee it goes at the payment. A no, no question, or an address past its daily limit: no such link.

## What if the person refuses after the link was mailed?
- The refusal wins: `pg_fs_refused_since()` reads the newest `marketing` and `group:<id>` answers since the link was made (one given elsewhere for the address only when proven, `form-join-after-yes.md`); the page then says the link has expired. The next send mails a new link, the same day too.
- A no that repeats the last one is recorded again while a confirmation mail is not answered (`pg_consent_log_mail_waits()`), by the person or by staff.
- A form changed in the meantime changes nothing: the link holds the contact, the group and the time.

## What if the registration or membership group is the form's list?
- The contact joins it at once, still at 0. The link is mailed while the contact's e-mail is off, as its press is the only place the yes is written. A group that is no mailing list mails none.

## What does the press write, in which order?
- The group row, the group's `opt_in` row, `contacts.opt_in` 1 with the `marketing` granted row, then the join is announced, then the `group:<id>` granted row (`pg_fs_confirm()`).
- The opt-in stands before the announce: a commercial "joined a contact group" campaign profile reads `contacts.opt_in` at that moment (`create_auto_email_campaigns()`).
- A failed opt-in write still announces the join, as the row is new only once; the page says it could not be saved and the button works again.
- Only the contact of the link is written; the address's other contacts keep their value.

## Tests?
- `tests/double_opt_in_doors_test.php`: one table for all doors, from the send to the press (SQLite).

Related: docs/memory/core/form-welcome-mail-at-confirmation.md, docs/memory/core/form-double-opt-in.md, docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/core/form-single-opt-in-resubscribe.md, docs/memory/designer/custom-form-fee-gives.md

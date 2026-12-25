---
name: double-opt-in-yes-at-confirmation
description: With double opt-in on, a form writes the person's yes to marketing e-mail only at the press on confirm_subscription.php: how the contact starts, what the press writes and in which order, the doors
module: form_gives, form_subscription
---

## When does a form with double opt-in write the yes to marketing e-mail?
- With double opt-in on, a form writes the person's yes to marketing e-mail only when they press the button on `confirm_subscription.php`. Owner (2026-12-24): `workflow/decisions-made-product-330.md`.

## How does a new contact of such a form start?
- As that of a form without a list: `opt_in` 0 with the mark `opt_in_unasked`; an address that refused keeps its refusal, 0 without the mark (`new-contact-keeps-opt-out.md`).
- `pg_form_contact_part()` (`includes/fn/form_gives.php`) hands `$sign_up_group_id`, 0 with double opt-in, to `pg_cf_new_contact_opt_in_sql()` and `pg_cf_new_contact_keep_opt_out()`. Every door passes there: a form sent in one go (classic, designed, in a pop-up), one saved for later, a fee's payment, auto-registration, and a submission staff, an application or an assistant make for a customer (never a list's yes).

## What if the registration or membership group is the form's list?
- The contact joins it at once, still at 0. The link is mailed while the contact's e-mail is off, as its press is the only place the yes is written. A group that is no mailing list mails none.

## What does the press write, in which order?
- The group row, the group's `opt_in` row, `contacts.opt_in` 1 with the `marketing` granted row, then the join is announced, then the `group:<id>` granted row (`pg_fs_confirm()`).
- The opt-in stands before the announce: a commercial "joined a contact group" campaign profile reads `contacts.opt_in` at that moment (`create_auto_email_campaigns()`).
- A failed opt-in write still announces the join, as the row is new only once; the page says it could not be saved and the button works again.
- Only the contact of the link is written; the address's other contacts keep their value.

## Tests?
- `tests/double_opt_in_doors_test.php`: one table for all doors, from the send to the press (SQLite).

Related: docs/memory/core/form-double-opt-in.md, docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/core/form-single-opt-in-resubscribe.md, docs/memory/designer/custom-form-fee-gives.md

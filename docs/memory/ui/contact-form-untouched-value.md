---
name: contact-form-untouched-value
description: Edit Contact: a stored value nobody touched is refused by no check and not written; a contact without a membership date could not be saved (#21086)
---

## What does Edit Contact's save do with a box nobody touched?
- `pg_contact_form_untouched()` (`includes/forms/contact_form.php`) names the columns whose box still says what the form was drawn with (`opened_values`, `core/form-left-open-hunt.md`).
- `pg_contact_form_keep_unchanged()` puts the stored value into the post only where the record moved meanwhile, and a stored empty form (`0000-00-00`, 0, 0.00, NULL) as '', the way an empty box posts it. A refused save therefore draws an untouched box as it was typed.
- The save does not write those columns (`pg_contact_form_kept_columns()`), so NULL stays NULL and a date such as `2027-00-10` stays as it is.

- "No end date" is sent as an empty or missing box, 0 or a zero date; `pg_contact_form_expiration_posted()` reads all as none, on Create Contact too.
- Only Create and Edit Contact ask `pg_contact_form_refusal_at()`. An import, a Workspace change and the Site API (which writes no end date) read it themselves.

## Which check still reads an untouched value?
- `pg_contact_form_problem()` takes the untouched columns and skips their checks: e-mail address, membership expiration date, commission rate, affiliate code (taken, or with commissions). A value the person changed is checked as before.
- Two are kept: a contact without any name, company, address or phone is refused until one is typed (`ui/contact-form-refused-save.md`), and an affiliate code another contact holds is refused when this save approves the contact.

## Why do three boxes draw an old value differently?
- The box must post back what is stored, or the save reads a change. The e-mail mask took the spaces out of a value that is no address (`pg_contact_form_email_mask()` leaves the mask off), the rate box cut a stored rate above 100 to 100 (no `data-inputmask-max` then), and a stored date that is none was printed as `10/0/2027` (shown as stored).

## What was the fault?
- From #20763 on, the stored `0000-00-00` went back into the post of every contact without a membership expiration date, and "The membership expiration date is not valid." refused the save (#21086).
- The tests of #20763 passed because their sample contact had a real end date and none ran the checks on what was put back. A test of a value put back uses the row as the database gives it when empty, and runs the checks on it.

Tests: `tests/contact_form_left_open_test.php`. Related: docs/memory/ui/contact-form-checks.md

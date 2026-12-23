---
name: form-stored-date-answers
description: What a date or date and time field prints for a stored answer that is no date (typed while the field was a text box): on the form views and in the form's e-mails
module: form_stored_date
---

## What does a date field print for an answer that is no date?
- The answer as it was given, escaped like any other: "next week", "15.03.2026". `prepare_form_data_for_output()` asks `pg_form_stored_date_readable()` (`includes/fn/form_stored_date.php`) first and treats the value as text when it is no date (#18833).
- Symptom before: "//next week" and "//15.03.2026" on the form item view, in form lists and in the form's e-mails; with a format, a date nobody gave ("1970").

## Which values are read as a date?
- Without a format: `Y-m-d` for a date, `Y-m-d H:i` (a space or a `T` between) for a date and time. The edit forms take the same shapes, so both show the same text.
- With a format (`%%d.m.Y%%`, `relative`): any value that starts with a `Y-m-d` date, so a date field that was a date and time field still prints its date.

Tests: `tests/form_stored_date_test.php`.

Related: docs/memory/ui/form-item-view-variables.md, docs/memory/ui/form-time-24-hour.md

---
name: custom-form-contact-width
description: A custom form answer connected to a contact field is refused when it is longer than the contacts column: where the width is read, the box's maxlength, which answers are not held to it
module: custom_form_outputs
---

## How long may an answer written to the contact be?
- The helpers are in `includes/fn/custom_form_outputs.php`.
- As long as its `contacts` column, read with `SHOW COLUMNS` (`pg_cf_contact_width()` over `pg_import_column_lengths()`): no list of widths in the code, so a widened column needs no change here.
- `custom_form.php` marks the field through `pg_cf_answer_length_error()`, with the sentence of `pg_cf_max_length_error()` ("{var:1} can be at most {var:2} characters long."). With a maximum length of the field's own the shorter one is named.
- Counted in letters; a line break counts as two, as the column stores it (the field's own maximum counts it once, `custom-form-max-length.md`).

## What does the browser get?
- `pg_cf_box_max_length()`: the shorter of the two as `maxlength`, on a classic form with a custom layout (`get_custom_form_screen_content.php`).
- A designed form (`pg_cf_apply_field_bindings()`) draws the control's own `maxlength` only.
- A classic form with the system layout is drawn by `get_form_info()` (`includes/fn/content.php`), which writes the field's own maximum only; the submit refuses the longer answer all the same.

## Which answers are not held to it?
- Not written to the contact: Connect to Contact off (`?connect_to_contact=false`), a field hidden by "Shown when".
- A field the visitor cannot see and so cannot shorten: hidden through the address (`?show_<id>=false`), or drawn as a hidden input by the page's own designed form (`pg_cf_field_drawn_hidden()`). The submission keeps the whole value; the contact's copy is cut as before.
- A pick list, radio button or check box (the choice is the site's), a rich text area (HTML), an office use only field's default.

## What was the symptom?
- A name longer than 50 characters or an e-mail longer than 100 was cut on the contact without a word, as the session is not strict; a cut e-mail is another address (#17947).

## When does the membership a form grants end?
- `membership_days` calendar days later (`pg_calendar_days_later()`), not that many times 86400 seconds: across a clock change it ended a day off (#17909).

Tests: `tests/custom_form_contact_and_files_test.php`.

---
name: bug-hunt-areas-form-field-form
description: The bug hunt of the form field form shared by Create Field and Edit Field (2026-12-05): three faults fixed, what was read clean, what was left
---

## Which area was hunted?
- `includes/forms/field_form.php`: the Field Type and Field Settings cards, the name check, the choices parser and its round trip, and the writes after a save (choices, trigger targets, sort order, last modified, custom layout warning). The screens `add_field.php` and `edit_field.php` were read only where they call it.

## What was fixed?
- Edit Field's Name box was escaped twice: the cards passed `h($field['name'])` to `liveform::output_field()`, which escapes again. A name with a quote showed as `Customer&#039;s` and the next save stored the entities. `pg_field_form_name_attributes()` gives the stored name raw.
- `pg_field_form_option_line()` compared a choice's value and label with `!=`, so label `01` with value `1` (or `1.50` / `1.5`) printed the label alone and a plain Edit Field save stored the label as the value. It compares as text.
- `pg_field_form_sorted_ids()` left the saved field out of the new order when the posted position was no longer a field of the form (deleted while the screen was open): the field kept its old sort order and tied with another. It now goes last.
- Tests: `tests/field_form_test.php`.

## What was read clean?
- The name check (blank, reserved characters, the collation lookup with the stored name excused), the type and number box checks, the upload rule and folder checks, the kept upload folder, the sent-back form (`pg_field_form_posted_field()`, `…_session_values()`), the quiz Correct Answer (raw through `prepare_form_data_for_output(…, false)`), the trigger target lookup, `pg_field_form_touch_owner()` and the layout warning.

## What was left?
- A pick list trigger with no options (`Region` or `Region=`) saves one empty target option and no "invalid trigger" notice (`count($target_options) == 0` never holds). The existing test pins it as before, and a trigger showing only the blank `Select…|` choice may be meant, so it was not changed.
- A trigger, or an upload folder part, on a choice of a type that does not use it is dropped without a notice.

## What was not run?
- No database or browser: unit tests of the pure parts and `php -l`.

Related: docs/memory/ui/field-shared-form.md, docs/memory/ui/field-form-checks.md, docs/memory/workflow/bug-hunt.md

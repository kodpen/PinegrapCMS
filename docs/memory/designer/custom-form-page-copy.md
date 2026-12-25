---
name: custom-form-page-copy
description: What Duplicate Page copies of a form: every column of the fields, choices and pick list targets, a field once, a designed form's settings and its field-id settings moved to the copy (#11453, #16276)
module: custom_form
---

## Which fields does a duplicated page get?
- A classic form page (custom form, shipping, billing, express order) copies its rows through `pg_cf_copy_page_fields()` (`includes/fn/custom_form.php`): every column of `form_fields` (quiz answer, RSS role, pattern, rules, translation switch), of `form_field_options` (administrator addresses, upload folder, pick list target moved to the copy's field) and the `target_options` of its choices (`pg_cf_copy_row()`, so a column a later step adds is copied too).
- Choices and triggers go through `pg_cf_copy_field_choices()`, shared with the product copies and the variant set template (#13392).
- Before #11453 a column list of its own dropped the quiz answers, RSS roles, patterns, option addresses and targets.
- A field whose name the copy already has is not copied again: a designed widget on the page wrote it in the first sync. A W22b page (custom form type, widget beside the classic layout) got every field twice.
- Fields pair by form type + lower-cased name (`pg_cf_copy_field_key()`), not by name alone: an Express Order page's shipping and billing forms may each hold a field of the same name. Keyed by name alone, the copy dropped the billing field and its pick list targets pointed at the shipping one (#16276). Widget rows are form type `custom`, like a classic custom form's, so they still pair by name.

## What does a designed form keep?
- A page of another type whose copied tree has an owning form widget gets the original's `custom_form_pages` row first (`pg_cf_copy_form_settings()`), named `<name>[n]` like a classic copy, so the first sync keeps it. It used to start with the defaults: no notification e-mail, the default confirmation, no fee.
- Then `pg_cf_copy_form_field_settings()` moves `schema_author` (`field:<id>`) and `share_image_field_id` to the copy's field of the same name (`pg_cf_copied_field_settings()`), else contact and none.
- Both steps are in `pg_page_copy_designed_form()` (`includes/fn/page_copy_parts.php`), shared by Duplicate Page and a design's copy (`record-copy-hunt.md`).
- Its choices take the original's e-mail addresses, upload folders and pick list targets (`pg_cf_copy_choice_settings()`, called from `pg_cf_copy_form_field_settings()` and `pg_cf_copy_page_fields()`): the first sync writes them from the design, which holds none (`custom-form-choice-settings.md`).
- A widget set to "existing form" of another page owns no form on the copy: nothing is copied.

## Does the copy share the form widget?
- Yes: both pages place one shared component, so a question changed on the copy changes the first page, and the next save of the first page deletes a removed question's answers there. "Make a copy for this page" in the designer sets them apart. Open: #19170 (needs a decision).

## Tests?
- `tests/custom_form_copy_test.php`, `tests/page_copy_parts_test.php`. No database here: the copy itself was not run.

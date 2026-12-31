---
name: staff-field-translation-default
description: A staff-only form field comes with "Include in translation" off unless the form is a collection: values 0 / 1 / 2 of form_fields.translate_values and the one function that answers
module: translate, custom_form
---

## Does a staff-only field go to the translation?
- Owner (2026-12-30): a field only staff see ("Hide from the visitor (staff only)", "Hide This Field from Submitter") comes with "Include in translation" off, an existing field as well as a new one; a form used as a collection keeps it on. Who wants it turns it on, and a switch turned by hand stays as set. Any other field comes with it on (`custom-form-translate-switch.md`).

## What do the values of `form_fields.translate_values` mean?
- 0: turned off by hand. 2: turned on by hand. 1: nobody turned it, the default, which is asked each time: off for a staff-only field of a form that is no collection, else on.
- A row from before counts as 1, also where somebody had turned the switch off and on again: the column did not tell the two apart.
- Because 1 is a question and not an answer, "Use as a collection" and the staff-only switch turn the default with them, and no save has to write it.

## Which function answers?
- `pg_tr_field_on($value, $office, $collection)` in `includes/fn/translate.php`; in a query `pg_tr_field_on_sql()`, the same rule as a condition; in the designer `_cfTranslateAnswer()`. A reader never tests the column by itself: `= '1'` leaves out a field opened by hand.
- Before the upgrade added the column every field counts as on; before `custom_form_pages.collection` exists no form is a collection.

## Who writes the value?
- The designer's save (`pg_tr_field_switch_set()`): 2 or 0, for a switch that was touched. The form writer (`pg_cf_translate_flag()`) keeps a row's value whole; a new row takes the control's `_cf.translate`: 0 or false, 2, anything else 1. `true` in an older design is 1: a layout conversion wrote it, no person.
- Add Field and Edit Field post what the switch was drawn as (`translate_values_shown`) beside it: the same answer keeps the stored value, another writes 2 or 0. So "Hide This Field from Submitter" ticked in the same save turns an untouched switch off.
- A draft written onto its live page: a field new there takes the draft row's value whole; one that is there is closed when the draft answers off, and never opened. The draft's mere default does not close a live field opened by hand. Both sides are asked with the live form's collection setting.

## When do the texts of such a field leave the store?
- With the first scan of the form's records (`pg_tr_extract_form_records()`) or the next save of the form's fields or its collection switch: their uses go, and a text nothing else uses goes with its translations. A text that had no use before the scan is not touched.

Related: docs/memory/designer/custom-form-translate-switch.md, docs/memory/core/translation-record-texts.md, docs/memory/workflow/decisions-made-product-480.md

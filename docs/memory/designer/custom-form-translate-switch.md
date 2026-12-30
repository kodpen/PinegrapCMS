---
name: custom-form-translate-switch
description: Per-field "Include in translation" switch of custom forms (form_fields.translate_values): the row is the record, how the designer writes it, extraction and render skip, legacy screens
---

## What does the switch do?
- `form_fields.translate_values` (TINYINT, default 1; migration step 11.0.26, PR #1347). 0 on a text box or text area: the answers visitors give in that field are not listed in Translations, not sent to an engine and not looked up when a form list or item view widget that includes its records draws them, so they never count toward a page's noindex under the "reviewed" policy.
- Field labels, help texts, validation messages and option labels stay translatable; the switch covers record values only.
- Why: `pg_tr_translatable()` guesses data from the value; icon names, codes or JSON are better marked once. Owner decision (2026-10-23): a per-field switch; existing and new fields stay included.

## Where is it set?
- Architect (2026-12-30): for a field that has a row the record is the column. `_cf.translate` in the canvas is only the first value of a new row, and the save of one page never writes into another page's design.
- So `pg_cf_translate_flag()` keeps a stored row's flag whatever the design says: an open tab or a restored older version changes nothing. Any type but text box / text area is written as 1, so a field changed to another type and back returns included.
- Designer, two places: the Form Field panel switch "Include in translation" (`sd-cf-translate`) and the list under a record widget's "Include the contents in translation" (`widget-translated-fields-list.md`). Both put a touched switch in `_swTrField` and show `_swTrFieldOn()`: touched, else the row. A control with no row writes `_cf.translate`.
- The design save sends only touched switches as `form_translate_fields`. `includes/designer_screen.php` writes them after the page forms are reconciled with `pg_tr_field_switch_set()`: the right to the form's page is asked again (`pg_form_person_may_change()`), only text boxes and text areas of a custom form, then `pg_tr_form_fields_saved()`. A refused switch goes back to the row's value; without the right both places show it closed, with the reason.
- Architect (2026-12-30): a draft written onto its live page (`pg_page_copy_form_onto()`: bundle, experiment) carries a closed switch, never an opened one; the activity log names one that stayed closed, as a publish must not start sending answers. A field new there takes the draft row's switch. Taking a bundle back reopens nothing.
- Duplicate page (`duplicate_page_f.php`) copies the column when the `SELECT *` row has it.
- Classic screens (`add_field.php`, `edit_field.php`): a "Include in translation" row for custom forms, shown for text box / text area by `change_field_type()` (`backend.src.js`). Other forms never write the column.

## Where is it read?
- Extraction: `pg_tr_extract_form_records()` adds `AND form_fields.translate_values = '1'`.
- Render: both widget SELECTs read `translate_values AS field_translate`; `pg_sw_index_form_data()` carries `translate`; `pg_tr_record_fields()` skips values `pg_tr_record_field_translatable()` rejects.
- Every reader probes the column (`pg_schema_has()` / `pg_tr_has_column()`): before the upgrade runs, the widgets still draw and every field counts as included.

## What stays stale after a switch changes?
- Store: nothing. A field switched out leaves it at the save, with the texts nothing else uses (`core/translation-record-texts.md`). A field switched back in is read with the next extraction.
- Pages: a translated page body or robots answer kept in a cache keeps its old verdict until the page is drawn again.

## How is it tested?
- `tests/custom_form_translate_test.php`: `pg_cf_translate_flag()`, a design save against rows that say otherwise, the posted switches and their right, the flag in `pg_sw_index_form_data()`, `pg_tr_record_field_translatable()`.

Related: docs/memory/designer/custom-form-rich-text.md, docs/memory/core/translation-translatable-text.md

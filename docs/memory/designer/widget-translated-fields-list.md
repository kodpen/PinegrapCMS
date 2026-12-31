---
name: widget-translated-fields-list
description: The list of a form's text fields under "Include the contents in translation" of a record widget: each field's own switch, the mark for one that seems not printed and the one for staff-only
---

## Why is there a list under the switch?
- Architect (2026-12-30): "Include the contents in translation" sends every text field of the form's records to the translation, also the fields the widget never prints, and the person who turned it on did not see that. No new switch and no new column: the per-field switch (`custom-form-translate-switch.md`) is shown where the choice is made.

## Which fields does it hold?
- The text boxes and text areas of the form the widget shows, in the form's order: the fields `pg_tr_extract_form_records()` reads.

## What does the switch of a row change?
- The form's field (`form_fields.translate_values`), so it holds for every widget that shows that form. Saved with the design, written to the column alone, with the edit right to the form's page; closed for a person without it (`custom-form-translate-switch.md`, "Where is it set?").

## What do the marks on a row mean?
- "Only the staff sees this field": the field is for office use only. Its switch comes off unless the form is a collection (`staff-field-translation-default.md`).
- "Seems not to be shown by this widget": a guess from the widget's own layout: no element of it seems to print the field. It switches nothing off by itself.

## Does a switched-off field keep a record's page out of the search engines?
- No. A field whose switch is off leaves the store at its save, so the record page's verdict counts the other fields only: noindex ends without clearing the page cache. A list never turns a page noindex. Pinned by `tests/widget_translated_fields_test.php`.
- Uses removed by hand while the switch is still on do keep the item page noindex: the field is due and untranslated.

Related: docs/memory/designer/custom-form-translate-switch.md, docs/memory/core/translation-record-texts.md

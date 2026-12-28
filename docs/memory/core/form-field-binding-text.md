---
name: form-field-binding-text
description: form_fields.contact_field is plain text (poll 468): the SMS Opt-In binding was stored empty; the one list every posted binding passes, the step that writes lost bindings
module: custom_form, form_binding_save, form_binding_fill
---

## Why is form_fields.contact_field plain text (PR #20789)?
- As an ENUM that ended at `image` it had no room for `opt_in_sms` (new in 2026.11.0): MySQL stored '' without an error, `custom_form.php` read no binding, and a visitor's tick left no SMS consent row.
- Now `VARCHAR(32) DEFAULT NULL`, collation kept; step `upgrade_2026_11_0_contact_binding_text()`.

## How do I add a binding?
- Add it to `select_contact_field()`, at most 32 characters; no migration step. `pg_cf_contact_fields()` reads that list. One that is no contacts column also goes into `pg_cf_contact_column()`.

## Who checks a posted binding (`includes/fn/form_binding_save.php`)?
- A field's binding is one of the list. `pg_cf_contact_field_takes($value, $stored)`: none, one of the list, or the one the field already has. Every write of a posted value asks it.
- Add Field and Edit Field: `pg_field_form_validate_contact_field()`; a value outside the list is an error and nothing is saved. A stored binding that left the list is offered in "Connect to Contact" and stays.
- A design's save (`pg_cf_sync_page_form()`): the rest is saved, the stored binding stays and the field is named in a warning (`pg_cf_contact_field_refused_text()`). A template install adds it to its warnings; a page copy, a draft written onto its page and an experiment log it.
- The Site API and MCP only read the binding. Copies of rows carry the stored value.

## Who reads the binding?
- `pg_cf_contact_column()` is true only for a binding of the list that is a contacts column; `pg_cf_contact_sms()` names the SMS question. A reader asks each by its own function: "not a column" does not mean the SMS question. The submit and the finish of a saved form skip any other value and store the answer in the submission alone.

## What about forms bound before the step?
- The step runs `pg_form_binding_fill('opt_in_sms')` (`includes/fn/form_binding_fill.php`): a row without a binding gets it where the page's published layout names it on that field's control. The row is found by `_pg_cf_wanted_fields()`, as the page's save finds it. A variant of a running or paused experiment counts for the fields only it draws. A second run writes nothing.
- Nothing is recorded for ticks sent before. A question of a classic form (no layout to read) has to be connected again on Edit Field.

Tests: `tests/form_field_binding_text_test.php` (each binding is put into the column's definition and read back).

Related: docs/memory/core/sms-consent-custom-form.md, docs/memory/workflow/decisions-made-schema-95.md, docs/memory/designer/custom-form-model.md

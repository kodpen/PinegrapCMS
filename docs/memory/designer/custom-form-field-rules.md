---
name: custom-form-field-rules
description: Visitor rules of a designed form field (form_fields.rules, step 11.0.135, PR #3737): "Not before today" and "Required when", where they are written and checked, the staff exemption, Cafe and Clinic.
module: custom_form
---

## What is stored?
- `form_fields.rules TEXT NULL` (step 11.0.135, decision #3669): a JSON object, NULL = no rule. Keys: `min_date` = `"today"` (a day picker only; a fixed date may come later without a migration) and `required_when`: `{"field": <other field's name>, "answers": [...]}` or up to three conditions (`custom-form-rule-conditions.md`).
- The other field is named, never its row id (a re-sync may renumber it), and found at check time without case (`pg_cf_rule_other_field()`). Gone or renamed: the rule asks nothing.
- `pg_cf_rules_clean($rules, $type)` is the one shape (drops unknown keys, `min_date` off a date, empty answers; a first-shape rule stays in it); `pg_cf_rules_json()` gives the column value or null.

## Where is it written?
- The designer keeps it on the field's first control as `props._cf.rules` (`_cfFieldLeadOf()`, the control `_pg_cf_controls()` reads). `_pg_cf_controls()` cleans it with the type (a month/week control counts as not a date), and `pg_cf_sync_page_form()` writes `$set['rules']` (NULL when none, only while the column exists).
- Designer rows in the Form Field panel: "Not before today" (switch, `<input type="date">` only) and "Require this field if" (condition rows, `custom-form-condition-rows.md`). Helpers `_cfRulesOf()`, `_cfWriteRules()` (an empty `_cf` is removed: PHP round-trip trap).

## Where is it checked?
- Site submissions: `custom_form.php` selects `rules` (probed with `pg_schema_has()`) and calls `pg_cf_check_rules($liveform, $field, $fields, $action == 'submit')` after the type, pattern and collection checks.
- `pg_cf_rule_verdict($rules, $value, $other, $today, $submit)` (pure): `min_date` refuses an ISO date before `$today` whenever given (saved for later too); an empty value passes. `required_when` requires only on submit, when the rule holds (`pg_cf_rule_holds()`; `$other` from `pg_cf_rule_answers()`).
- Today is `pg_cf_rules_today()` = `date('Y-m-d')` in the default zone init.php sets from `TIMEZONE`.
- Message: the field's own `validation_message`, else "{var:1} cannot be before today." / "{var:1} is required.".
- A visitor's edit on a record page (`edit_submitted_form.php`) too, by `pg_submitted_form_check_visitor_rules()` (PR #20383): `core/form-item-view-edit-access.md`.
- Staff paths are exempt (the panel edit, the record's form editor, API, MCP): staff can record yesterday's booking. A test guards this.

## And in the browser?
- `pg_cf_apply_field_bindings()`: a day picker with `min_date` gets `min` = today; a field with `required_when` (not always required, not a box of a group, not rich text) gets `data-pg-required-when` = the other field's id (its posted name, `id` or `id[]`) and `data-pg-required-answers` (JSON), or `data-pg-required-rule` for a rule of conditions (`pg_cf_rule_attrs()`).
- `pg_cf_validation_script()` switches `required` on change/input; a disabled control (hidden by "Shown when") is no answer. Hiding a field is the separate `shown_when` rule (`custom-form-shown-when.md`).
- A cached page may carry yesterday's `min`; the server refuses anyway.

## Templates?
- Cafe: reservation date (`cf-res-date`) and catering date (`cf-quote-date`) `min_date`; the catering address `required_when` and `shown_when` delivery = `lang('Delivered to us')` (the radio's own value). Clinic: preferred date (`cl-appt-date`); the policy number (`cl-appt-policy`) `shown_when` insurance = Private insurance ([[design-template-form-fees]]). Set at install; installed sites get no data step.

## Tests?
- `tests/custom_form_rules_test.php`: cleaning, JSON, today boundary and zone, several answers, missing/renamed field, the migration step, derivation from controls, sync and site check sources, staff exemption, browser side, templates.

Related: docs/memory/designer/custom-form-sync.md, docs/memory/designer/custom-form-render.md, docs/memory/workflow/decisions-made-schema-6.md

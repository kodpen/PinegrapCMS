---
name: custom-form-shown-when
description: "Shown when" rule of a designed form field (rules.shown_when): hidden row and disabled controls in the browser, value dropped and checks skipped on the server, cascade, designer row.
module: custom_form
---

## What is stored?
- `rules.shown_when` beside `required_when` in `form_fields.rules` (no schema change): the first shape `{"field": <other field's name>, "answers": [...]}` or up to three conditions; the shape, cleaning and tests are in `custom-form-rule-conditions.md`.
- The other fields are found by name without case; a condition on a gone field, or on the field itself, asks nothing; with none left the field is always shown, in the browser and on the server alike (#11453). A staff-only field counts as gone for what visitors see (`custom-form-rule-on-staff-field.md`). Renaming the other field, or one of its option values, in the designer moves the rule with it (`custom-form-condition-rows.md`, `required_when` too).

## What does the server do? (owner, #5035 question 1)
- `custom_form.php` works out `$shown_when_hidden = pg_cf_shown_when_hidden($fields, $values)` before the checks, from the values `pg_cf_rule_value()` reads (posted value, file name for an upload).
- A hidden field: value set to `''` in the liveform (an upload's `$_FILES` entry emptied), no required/type/rule check, nothing written to the contact (an unanswered question never clears a contact column). Its `form_data` row is stored empty. Submit and save for later alike.
- `pg_cf_rule_verdict(..., $shown)` returns `hidden` when the rule does not hold (`pg_cf_rule_holds()`).
- Cascade: a hidden field answers nothing, so a field shown by it is hidden too. Worked out from "all shown" and only ever hiding more, so two fields that show each other cannot flip.
- A field group's or a step's rule reaches each field in it as `shown_with` and hides it the same way (`custom-form-group-rule.md`).
- Decision #2450 (a value condition never hides a required control) stays the widgets' rule; a form field's own `required` yields to `shown_when`.

## And in the browser?
- `pg_cf_apply_field_bindings()` writes the rule's attributes (`pg_cf_rule_attrs()`: `data-pg-shown-when` + `-answers` for the first shape, `data-pg-shown-rule` for conditions) on every control of the field, boxes of a group and required fields included.
- `pg_cf_validation_script()` decides through `window.PgFormRules.ruleHolds()` and hides the field's row (`hidden`) and disables its controls on change/input and at load, so a cached page never shows a stale branch. Row = the largest box around the control holding no control of another field, up to the form or a step `fieldset`; a control placed straight in the form is its own row (its label stays). A control the switch disabled is marked `data-pg-shown-off`; only those are enabled again.
- After Back the browser fills answers in late, with no change event: the rules are worked out again on `pageshow` (`custom-form-rules-after-back.md`).
- It runs before the `required_when` switch, which skips disabled controls: a hidden field requires nothing of another. The steps script (`custom-form-steps.md`) already skips disabled controls and `[hidden]` rows.

## Designer?
- Form Field panel row "Show this field if" below "Require this field if": the condition rows of board C1 (`custom-form-condition-rows.md`), written on the field's lead control through `_cfRulesOf()` / `_cfWriteRules()`.
- Canvas: the lead control's wrapper gets `sd-cf-shown-chip` with "Shown when <field>", the first condition's field, either shape (not drawn over a value-condition chip); the field's row is drawn at 55 % and "Try the form" acts out the rule (`form-try-canvas.md`).

## Tests?
- `tests/custom_form_shown_when_test.php`: cleaning, verdict, hidden set with cascade, groups and a cycle, drawn attributes, parity of a rule-less control, script order, submission source, designer row.

Related: docs/memory/designer/custom-form-field-rules.md, docs/memory/designer/custom-form-steps.md

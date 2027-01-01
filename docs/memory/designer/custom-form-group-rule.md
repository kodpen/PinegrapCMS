---
name: custom-form-group-rule
description: "Show this group if" / "Show this step if" (board C2): kept on the node, saved into each field as shown_with, the whole box hidden on the site, a hidden step skipped
module: custom_form
---

## Where is the rule kept?
- On the node: `_cf.rules.shown_when` of a field group (any box of the form that is no control) or of a step break (section `form_step`), in the conditions shape of `custom-form-rule-conditions.md`. No "Required when" on either (board C2 line 1).
- The design save (`_pg_cf_controls()`) writes the rules around a field into its own `form_fields.rules` as `shown_with`: a list of rules, the outer first (the step, then the groups inside it), at most `pg_cf_shown_with_max()` (8). What a control itself carries under `shown_with` is replaced, never kept (`_pg_cf_rules_with()`). So `custom_form.php` needs no tree to drop a hidden field.
- Step membership follows the site: only the first container holding step breaks is stepped (as `pg_cf_apply_steps()`); a break in a second container hides nothing.
- `pg_cf_rules_clean()` keeps `shown_with` through `pg_cf_shown_with_clean()`; `pg_cf_node_group_rule($node)` reads a node's rule (null for a control).

## What does the server do?
- `pg_cf_shown_when_hidden()` hides a field when its own `shown_when` does not hold or any of its `shown_with` rules is `false` (null, every named field gone, asks nothing; a staff-only field: `custom-form-rule-on-staff-field.md`). Same cascade, from "all shown" only hiding more. A hidden field's value is dropped and its checks skipped, as for `custom-form-shown-when.md` (board C2 line 3).
- A group's rule may name a field inside it: it is read with that field's value, as in the browser; the designer offers only fields outside the box.

## What does the site draw?
- `pg_cf_apply_field_bindings()` writes `data-pg-group-rule` (the rule as JSON, field ids for names, `pg_cf_rule_attrs()` with prefix `data-pg-group`) on the group's element or the break; `pg_cf_step_groups()` carries a break's attribute to its step `fieldset` (key `rule`, only when present, so a form without rules draws byte for byte as before).
- `pg_cf_validation_script()`: a group whose rule is false gets `hidden` and `data-pg-rule-off`; every field in it is off (controls disabled, `data-pg-shown-off`) in the same loop as the field rules. A step of a stepped form is never un-hidden there: the steps script shows it.
- `pg_cf_steps_script()` asks `PgFormRules.stepPlace(off, i)` (in `assets/js/pg_form_rules.js`): "Step n of m", the bar and the titles count only shown steps (a hidden step's title `li` is hidden), Next / Back go to the next / previous shown step and hide when there is none. Every input and change re-places the current step; a hidden step asked for (a draft restored into it, Start over) gives way to the next shown one, else the one before.

## Designer?
- `_cfHolderSection(n)` / `_cfBindHolderSection()`: a section "Field group" or "Step" with the row "Show this group if" / "Show this step if", the C1 rows of `custom-form-condition-rows.md` (`_cfRuleRowsHtml()` with its own hint, `_cfBindRuleRows()` with a `holder`). Shown for a step break, or a box of the form holding two fields or more, or one that has a rule.
- A step holding the Submit button warns in amber that the form cannot be sent while it is hidden.
- Renaming a field or an option moves group and step rules too (`_cfRuleNodesOf()`). On the canvas a group or step with a rule carries the chip and the 55 % draw, and "Try the form" hides it (`form-try-canvas.md`).

## Tests?
- `tests/custom_form_group_rule_test.php`: cleaning, the save (group, step, both, second container), hidden by group, by step and by both, a gone field, the drawn attributes, the scripts, the step count under Node, the designer wiring.

Related: docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-steps.md, docs/memory/designer/form-conditions-drawing.md

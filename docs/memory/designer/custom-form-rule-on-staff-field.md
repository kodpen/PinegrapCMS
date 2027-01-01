---
name: custom-form-rule-on-staff-field
description: A rule of a field, group or step visitors see that reads a staff-only field: that condition is asked nowhere (#24048); where it is left out, what the Studio shows [decision]
module: custom_form
---

## What happens when a visitor's question waits for a staff-only field?
- Decision, architect (2027-01-01, #24048): for a visitor a field with "Hide from the visitor (staff only)" is like a deleted one. A condition on it, in the rule of a field, a group or a step visitors see, is asked nowhere: browser, server, stored record, "Try the form". The other conditions stand; with none left the field is always shown. "Require this field if" the same. The field's own "Required" stays.
- Why: a required question that is silently never asked is worse than one always asked; the designer cannot see it. Before, the visitor never saw the question (an undrawn field answered ''), while the stored record held the staff field's default, so the staff's Save asked for it.
- A rule between two staff fields, and a staff field's rule on a visitor's field, work as ever. It does not depend on who opens the form: staff who see the staff fields on the page get the same answer.

## Where is the condition left out?
- PHP: `pg_cf_rule_field_rows(…, $seen)` answers null for a staff row when what carries the rule is seen; `pg_cf_rule_answers()` and `pg_cf_rule_attrs()` pass it on. A query whose rows go into `pg_cf_shown_when_hidden()` or `pg_cf_check_rules()` must select `office_use_only`.
- A group or a step is seen when it holds a field visitors see, or no field at all (`pg_cf_nodes_seen()`). The design save leaves the condition out of `shown_with` (`pg_cf_rule_for_visitors()`), so a staff field inside such a group is not hidden by it either; the page's drawing does the same. A group of staff fields only keeps its rule. The design's own `_cf.rules` is never changed: switch the field back and save, and the rule holds again.
- "Try the form": `PgFormTry.plan()` drops the same conditions, so nothing is faded for them either.

## What does the Studio show?
- `_cfRuleOthers()` offers no staff field to a field, group or step visitors see; a staff field is offered every field.
- A condition that stands already has the amber row of a deleted field, with "Only staff fill in this field." and "This condition asks nothing.". The chip on the canvas names the first condition that is asked, and is not drawn when there is none.
- Under "Hide from the visitor (staff only)" one sentence says that a rule of something visitors see waits for this field.

## Tests?
- `tests/custom_form_rule_staff_field_test.php`: the server, the stored record, the drawn attributes and "Try the form" on the same forms (the issue's, two staff fields, a chain, a group, a step), the Studio's helpers under Node.

Related: docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-group-rule.md, docs/memory/designer/custom-form-condition-rows.md

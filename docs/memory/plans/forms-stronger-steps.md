---
name: forms-stronger-steps
description: Steps FS1 to FS4 of plan forms-stronger, the conditions: the rule's wider shape on the server and the site, the condition rows of the panel, a rule on a group and a step, "Try the form" on the canvas
---

## Where is the plan?
- `forms-stronger.md`. Its holder, the architect, marks lines `free`. The drawing: `designer/form-conditions-drawing.md`. Fields: `forms-stronger-steps-2.md`; summary: `-steps-3.md`.

## Which steps?
- FS1 (M, `free`) The rule's wider shape, server and site. No screen.
  - `shown_when` and `required_when` in `form_fields.rules` take `{"join": "all"|"any", "conds": [{"field", "op", "answers"}]}`: up to three conditions; `op` is `is`, `is_not`, `filled`, `gt`, `lt`. Today's `{"field", "answers"}` is read as one `is` condition and stays as stored.
  - `pg_cf_rules_clean()`, `pg_cf_rule_verdict()` and `pg_cf_shown_when_hidden()` (the cascade included) follow; `gt` and `lt` compare numbers, and dates as dates; a condition whose field is gone asks nothing.
  - The site script reads the same shape from the control's attributes; a form with only today's rules keeps today's attributes.
  - The vectors file and the JavaScript twin of the verdict, used by the site script and later by FS4.
  - Test: each test, both joins, a cycle, a gone field, parity of an old rule.

- FS2 (M, `free`) The condition rows: board C1, lines 1 to 9. After FS1.
  - Both rows of the Form Field panel ("Shown when", "Required when") become the rows of C1 and write the shape of FS1; an old rule is rewritten only when its rows are changed.
  - Renaming the other field, or an option's text, moves the rule with it (`_cfRenameField()` and the Options panel).
  - Screen check: one row, three rows with "any of these", a gone field, a phone.

- FS3 (M, `free`) A rule on a field group and on a step: board C2, lines 1 to 3. After FS2.
  - The group's and the step's rule is kept on its node; the design save writes it into each of its fields' rules (key `shown_with`), so `custom_form.php` needs no tree to drop a hidden field.
  - The site hides the whole group or step; the steps script leaves a hidden step out of the count, the titles and Back / Next (`designer/custom-form-steps.md`); a draft restored into a hidden step opens the first shown one.
  - Test: a field hidden by its group, by its step and by both; the step count.

- FS4 (M, `free`) "Try the form" on the canvas: board C3, lines 1 to 6. After FS3.
  - The switch runs the twin of FS1 on the canvas form: rules, required marks, steps. Nothing is posted, nothing typed reaches the tree or the save.
  - Off: the 55 % draw and the chip for every node with a rule, groups and steps included.
  - Screen check: off, on with an answer that opens a field, a stepped form, a phone.

Related: docs/memory/plans/forms-stronger.md, docs/memory/designer/form-conditions-drawing.md, docs/memory/designer/custom-form-shown-when.md

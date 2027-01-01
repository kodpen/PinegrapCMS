---
name: custom-form-condition-rows
description: The condition rows of a designed form field in the Form Field panel ("Show this field if", "Require this field if", board C1): what they write, an old rule kept until changed, renames that move a rule
module: custom_form
---

## What does the panel show?
- Two rows in the Form Field panel, "Require this field if" then "Show this field if" (board C1 of `form-conditions-drawing.md`), drawn by `_cfRuleRowsHtml(kind, rule, others)`, wired by `_cfBindRuleRows()`. Shown when the form has another field or the field already has a rule.
- No condition: one pick list "— Never required by a rule —" / "— Always shown —" of the other fields by label. Picking one adds the first row (test "is", no answer yet).
- Both rows stand under their labels (`.sd-row-stack`, the panel's full width). A row: other field, test, "×" on one line, the answer part under it; in a narrow column (`.sd-rcol-narrow`, a phone) the other field takes a line of its own. Tests "is", "is not", "is filled", plus "is greater than" / "is less than" for a number, range, date, time or date-and-time box (a rating and a scale join when their kinds land). The test in use always stays listed.
- Answer part: a pick list or a group of boxes gives its options as chips with "×" plus "— Add an answer —" (`_cfRuleOptionsOf()`, values from the Options panel's reading `_sdReadChoices()`); any other field a text box; greater and less a number box (a date, time or date-and-time box for those fields); "is filled" none.
- Two rows or more: "all of these" / "any of these" above them. "+ Add condition" under the rows, up to three (`CF_RULE_MAX_CONDS`, equal to `pg_cf_rule_max_conds()`; a test checks both constants).
- A row whose other field is gone: amber tint (the choices editor's warning colours) with "This field is no longer in the form."; its pick list keeps "<name> (not on this form)". A staff-only field in the rule of something visitors see stands the same way, in its own words (`custom-form-rule-on-staff-field.md`).

## What is written?
- Every change writes `{join, conds: [{field, op, answers}]}` (`_cfRuleStore()`): "is filled" keeps no answer, greater and less the first. The last row removed deletes the key. A row still missing an answer stays in the tree; the server's `pg_cf_rules_clean()` leaves it out of `form_fields.rules`.
- A rule in the first shape is read through `_cfRuleShape()`, a copy: drawing it never rewrites it; only a change to one of its rows stores the new shape (C1 line 9). Answers beyond the first on a text-box field show as chips.
- Changing the other field clears the answers; switching between a compare test and the others clears them too.

## What moves a rule?
- Renaming a field (`_cfRenameField()`) moves every rule naming it, in either shape (`_cfRuleRenameField()`).
- Changing an option's value in the Options panel (`_sdBindChoices()` commit, `_cfMoveRuleAnswers()` before `_sdWriteChoices()`) moves the answer in every rule on that field (`_cfRuleRenameAnswer()`), in either shape.
- Only a row-by-row change of the same count of options is followed; the bulk editor with a changed count is not. Only an answer that is gone moves, to one that is new, so options put in another order keep their rules (`_cfMoveRuleTexts()`). A label change keeps the value, so nothing moves.
- A renamed column of a table question moves the rules of each of its rows, from the panel or typed in the head's cell (`custom-form-table.md`).

## Tests?
- `tests/custom_form_condition_rows_test.php` runs the pure helpers under Node (old shape read untouched, store per test, both renames) and reads the wiring; `tests/custom_form_shown_when_test.php` the panel row.

Related: docs/memory/designer/custom-form-rule-conditions.md, docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/form-conditions-drawing.md

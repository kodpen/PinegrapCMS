---
name: bug-hunt-areas-custom-form-rules
description: Bug hunt of custom form rules and field kinds (2026-12-05): rule shape, condition rows, kind key, Star rating, form name, awaits_reply; what was fixed, read clean, left
---

## Which area and files?
- Custom form rules and field kinds, built by forms-stronger (FS1, FS2, FF1) and forms-counted-right (FN1, FN4): `includes/fn/custom_form.php`, `includes/fn/custom_form_kind.php`, `assets/js/pg_form_rules.js`, the custom form parts of `includes/fn/widgets.php` and `includes/fn/content.php`, the condition rows in `style_designer.src.js`.
- Hunted in the PR `[iş] Bug hunt: custom form rules and kinds`.

## What was fixed?
- "Show this field if" / "Require this field if" on a time field offered "is greater than" and "is less than" with a time box, but neither twin compared times of day (`10:30` is no number and no ISO date), so the rule never held on the site or on the server. `pg_cf_rule_compare()` and `PgFormRules` compare two `HH:MM` (seconds optional) values as times now; vectors added to `tests/fixtures/form_rules/vectors.json` (`designer/custom-form-rule-conditions.md`).

## What read clean?
- The PHP and JS verdicts, fuzzed against each other over 4,000 conditions (case, Turkish dotted I, sigma, decimal comma, signs, lists, blanks): no difference.
- Rule cleaning (both shapes, three conditions, ops and their answers), the drawn attributes, gone fields and a self-naming condition, the shown cascade on the server and in the browser (hidden field as no answer, disabled controls), `required_when` against a hidden field, upload fields hidden.
- The condition rows: start, join, field change resetting greater/less, op change, chips, add and remove, rename of a field and of an option moving the rules.
- The kind: `pg_cf_kind_clean()` and its designer twin, options 1 to N, the default kept, the draw from the stored kind, "4 / 5" in the mails and record pages, the rating's click-to-clear and the How many fill.
- The shared form name: keeping it on the widget, the pages that still place it, a stranger numbered, the other pages renamed; `awaits_reply` value, write and copy.

## What was left?
- `pg_cf_number_form_name()` cuts every name to 90 characters to leave room for `[n]`, even when no number is added; older behaviour shared with the legacy screens, low harm, not changed.

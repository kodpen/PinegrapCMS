---
name: custom-form-rule-conditions
description: "Shown when" / "Required when" rule shape: up to three conditions, all or any, is / is not / filled / greater / less; the first shape kept; JS twin PgFormRules and its vectors file
module: custom_form
---

## What shape does a rule take?
- `rules.shown_when` and `rules.required_when` take `{"join": "all"|"any", "conds": [{"field", "op", "answers"}]}`: one to three conditions (`pg_cf_rule_max_conds()`), `op` one of `pg_cf_rule_ops()`: `is`, `is_not`, `filled`, `gt`, `lt`. No schema; cleaned by `pg_cf_rules_clean()` through `pg_cf_rule_clean()` / `pg_cf_rule_cond_clean()`.
- Cleaning: an unknown join is `all`, a missing op is `is`, an unknown op or a condition without a field drops it; `filled` keeps no answer, `gt` / `lt` keep the first one; `is` / `is_not` without an answer are dropped. No condition left = no rule.
- The first shape `{"field", "answers"}` is read as one `is` condition (`pg_cf_rule_conds()`) and cleaned in that shape: a stored rule is never rewritten by an update. The designer writes the shape of conditions, and an old rule only once one of its rows is changed (`custom-form-condition-rows.md`).

## How is a condition decided?
- `pg_cf_rule_holds($rule, $values)` (pure): `$values` keyed by `pg_cf_rule_key()` of the field's name (trimmed, lower case). Answers `true`, `false`, or `null` when no condition's field is there.
- A condition whose field is gone (or, for `shown_when`, names the field itself) asks nothing: it is left out; `any` with only gone fields is `null`, never `true`.
- `is` / `is_not`: one of the answers, trimmed and without case (`pg_cf_rule_answers_match()`); with nothing given, `is_not` holds. `filled`: any non-blank value (a ticked box). `gt` / `lt`: numbers as numbers (a decimal comma too), ISO dates (with a time or not) as dates, times of day (`HH:MM`, seconds optional) as times; anything else, or blank, does not hold (`pg_cf_rule_compare()`).
- `pg_cf_rule_verdict()` takes `$shown` / `$other` as `array('by_field' => …)` from `pg_cf_rule_answers()`, or one value for every named field (the first shape's callers). `shown_when` hides when it is `false`; `required_when` requires when it is `true`.
- `pg_cf_shown_when_hidden()` keeps the cascade: a hidden field answers `''`, worked out from "all shown", only ever hiding more, so a cycle cannot flip.

## What does the site get?
- `pg_cf_rule_attrs()`: a first-shape rule keeps `data-pg-shown-when` / `-answers` (and `data-pg-required-when` / `-answers`) byte for byte; a rule of conditions gets one `data-pg-shown-rule` / `data-pg-required-rule`, the rule as JSON with each field's id (its posted name) for its name, gone fields left out, nothing when none is left.
- `pg_cf_validation_script()` inlines `assets/js/pg_form_rules.js` (`pg_cf_rules_script_source()`, comments stripped), which defines `window.PgFormRules` (`conds`, `condHolds`, `ruleHolds`), the twin of `pg_cf_rule_holds()`. Both attribute shapes go through it; "Try the form" on the canvas runs the same file (`form-try-canvas.md`).

## Tests?
- `tests/fixtures/form_rules/vectors.json` is read by both twins: `tests/custom_form_rule_shape_test.php` runs the PHP and, under Node, the JS. Also each op, both joins, a cycle, a gone field, the drawn attributes and the parity of a first-shape rule.

Related: docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-field-rules.md, docs/memory/designer/form-conditions-drawing.md

---
name: form-try-canvas
description: "Try the form" on the canvas (board C3, FS4): the switch on a Custom Form's band, the part formtry and its pure runner PgFormTry, the 55 % fade while off, what is never saved
---

## Where is the switch?
- On the selected Custom Form widget's band (the indigo "Custom Form — Data Binding Area" strip under its frame), as a toggle chip "Try the form" (`_sdCfTryChip()`). Off at every load: `_sdCfTrying` (sid => true) lives in the editor's memory only. On a phone the band and its label stay.
- The drawing (owner 2026-12-04, `form-conditions-drawing.md` C3) puts it there, not in a menu: the band rule of `designer-light-and-simple.md` yields to it.

## What does on do?
- `_sdCfTrySet()` clears the selection (no ring or handle over the form) and redraws; going off chooses the widget again. `_sdCfTryRun()` gives the widget `sd-cf-trying` (a green frame drawn by `::after`, the band kept in view), the line "Trying the form. Nothing is sent." above the form, then `_sdPartCall('formtry', 'apply', [inner, tree, sid])`.
- The part (`includes/designer_parts/formtry.php`, `when` always): `pg_form_rules.js` (the site's twin), `pg_form_try.js` (pure: `PgFormTry.plan()`, `verdict()`), `style_designer_formtry.js`.
- `plan()` reads the tree through an accessor (kit: `_cfFieldsOf`, `_cfRulesOf`, `_cfIsFormControl`, `_cfControlName`, `_sdIsFormStepBreak`): each field's rows (the largest box holding no control of another field, as the site), groups and steps with "Show this … if", the steps of the first container with a break (empty ones and other breaks dropped), the designed step buttons.
- `verdict()` is the site's: from "all shown", a hidden field answers nothing, only hiding more; a hidden group or step hides its fields; "Required when" only on a shown field.
- Hidden rows get `sd-cf-try-off` and their controls `disabled` (`data-sd-try-off`); `required` follows its rule. A stepped form shows one step (`sd-cf-try-step-off` on the rest); the canvas's progress and Back / Next samples are made live, or the designed step buttons are used; `PgFormRules.stepPlace()` counts only shown steps. Next checks the step (`was-validated` on it, `reportValidity()`); Submit checks the form and, when it would send, puts the same line under the button.
- A click inside the widget is caught on its inner box (capture) and selects nothing; links do not move the canvas. Chips, toolbars and notes inside are hidden.

## What is never saved?
- The part writes no node: values live in its `memory[sid]` only, so a redraw while trying keeps them; `drop(sid)` forgets them when the switch goes off (the redraw shows the design again). The test reads that no `.props` write, `saveState` or `_sharedDirty` is in the part.

## What shows while off?
- A field's row, a group or a step with a "Shown when" rule is drawn at 55 % (`sd-cf-rule-fade`, a filter: `opacity` would count in the contrast check; marked by the part's `fade()`, called on each draw of a form holding such a rule; first draw loads the part). Its chip "Shown when <field>" (core, any node with `_cf.rules.shown_when`, groups and steps included) keeps full colour in the row or one box down.

## What else was fixed on that screen?
- A radio or check box group's first answer floated right of the legend on the canvas: the legend's wrapper stood between it and Bootstrap's `legend + * { clear:left }`. Canvas rule `fieldset > .sd-wrap:has(> legend) + * { clear:left; }`.

## Tests?
- `tests/form_try_canvas_test.php`: the part's bundle, rules and cascade, a cycle, rows and groups, steps (empty, hidden, the designed buttons), the core wiring, nothing written into the design.

Related: docs/memory/designer/form-conditions-drawing.md, docs/memory/designer/custom-form-rule-conditions.md, docs/memory/designer/custom-form-group-rule.md, docs/memory/designer/designer-parts-on-demand.md

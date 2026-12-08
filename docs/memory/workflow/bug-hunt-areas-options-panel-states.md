---
name: bug-hunt-areas-options-panel-states
description: Bug hunt of the Options panel states model and the census's other pure parts (2026-12-08): one fault fixed, one issue opened, what read clean
---

## What was read?
- `assets/js/pg_option_states.js` (states, Transition, Transform, effects, Text, Cursor), its part `style_designer_states.js`, `pg_easing_curve.js` against `pg_fx_curve_numbers()`, `pg_spacing_box.js`, `pg_options_review.js` with `style_designer_review.js`, and their tests. Area `options-panel-states` of `bug-hunt-areas-10.md`.
- Not read again: `pg_options_search.js` (`bug-hunt-areas-designer-search.md`), `pg_clip_shape.js`, `pg_bg_layers.js`, `pg_size_style.js`, `style_designer_curve.js` (`bug-hunt-areas-designer-shapes-backgrounds.md`), `pg_grid_*.js`; `style_designer.src.js` is held by #14330.

## What was fixed?
- A change of the Transition or Easing row rewrote the duration: one past 1,000 ms (`1.5s`) became `1000ms`, a list (`200ms, 400ms`) went back to the look's `var(--pg-duration)`. `transWrite()` now keeps the written duration unless the Duration row changed it; a typed value still runs to 1,000 ms. Test: `test_designer_option_states_transition_keeps_duration`.

## What became an issue?
- #14359: under a state the Border row writes the `border` shorthand with `--bs-border-color` and `--bs-border-width`; its `.pgs-xxxxxx:hover` rule beats Normal's `.border-primary` and `.border-3`, so Hover's "All" shows a grey 1 px border. The fix changes what a state writes: a decision.

## What read clean?
- `decls()` for every colour, border, radius, opacity and shadow class the rows offer; write, read back, clear, the rule placed before the class's at-rules; Transform's state pairs following Normal; Filter values equal to Normal's read as not set; Text and Cursor values no row reads kept as `own`.
- The curve numbers equal to the PHP twin; the spacing box's axis and all-sides classes cleared side by side; the review list's order and "Reset all".

## What was left?
- A corner row set under a state (End) counts two options and dots three rows (the corners are shared); a hand-written `transition` shorthand inside the reduced-motion rule beats the rows' longhands; `write()` drops a comment in a state's rule. Small, no issue.

## How was it checked?
- Under Node with `pg_user_styles.js`; no browser run, the canvas and the panel were not opened (no screen changed).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/designer-options-states.md, docs/memory/designer/designer-options-transition.md

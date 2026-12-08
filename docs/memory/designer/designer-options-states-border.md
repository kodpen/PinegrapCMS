---
name: designer-options-states-border
description: A state's Border row writes only which sides have a line; width and colour stay the state's own, else Normal's, else 1 px, via two :where(:not()) fallback rules (#14359)
---

## What does a state's Border row write?
- Architect (2026-12-08): a state's Border row only changes which sides have a line. Width and colour come from the state's own Width/Color row, else Normal's, else the default (1 px, `--bs-border-color`), as the panel shows Normal's values in grey.
- The line is the side's style (`border-style`, `border-top-style`, `border-inline-start-style` …: `var(--bs-border-style) !important`), never the `border` shorthand. None stays `border: 0`.
- Before the state's rule, two fallback rules while it draws a line: `.pgs-x:hover:where(:not(.border-1, … .border-5))` with `border-width`, and the same with Normal's colour classes and `border-color`. Normal's value is read live, never copied into the state's rule.
- Weight: the fallbacks weigh as the state's rule (0,2,0) and stand before it, so the state's own rows win; they beat Normal's `.border-0` (0,1,0). The canvas view writes the same fallbacks (`PGOptionStates.fillCss()`).
- Symptom (#14359): Normal Top + Primary + 3, Hover All drew four grey 1 px sides: the shorthand (0,2,0) reset Normal's `.border-primary` / `.border-3`.
- A rule saved in the old form (`border: … !important`, `border-top: …`) reads back (`match()`, `legacy()`) and takes the new form the next time the Border row is written; no migration (the State row first ships in 2026.11.0).
- A border width or colour typed in Normal's base rule (not a row) loses to the fallbacks.

## Where is it tested?
- `tests/designer_option_states_test.php`: `border_keeps_normal` resolves the cascade of Bootstrap 5.3.8's own rules and the written User Styles; `border_old_form` the saved shorthand.

Related: docs/memory/designer/designer-options-states.md

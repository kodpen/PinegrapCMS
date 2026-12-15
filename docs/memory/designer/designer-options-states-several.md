---
name: designer-options-states-several
description: The State row in the Options panel of several selected elements: which states, "— Multiple —" under a state, one write to each element's own class in one undo step, what stays single-element only
---

## When does the panel of several elements show the State row?
- As its Style tab's first row, as one element's panel does, when every selected element may have a custom style (`_sdStateNodes()`: none is the page root, inside a system widget or a shared component). Otherwise no row, as before.
- Its states are those every element takes (`_sdStatesForAll()`): Focus and Pressed only when each is a link, a button, a control, a `btn` or a `nav-link`.
- A state's ring shows when any selected element holds a value in it. The state is kept while the same elements and the Style tab stay open (`_sdOptStateId` is the elements' ids joined, `_sdStateKey()`).

## What does a row show under a state?
- Each element's own custom style class is read (`PGOptionStates.readAll()`); a row is set when one of them sets it. One value when every element holds the same; "— Multiple —" when they differ or only some set it (`PGOptionStates.rowAll()`, drawn by `_sdMcDrawMixed()`).
- Under a state the core does not mark the Style tab for Normal (`_sdMcMark()` is skipped there); the part marks it with the state's values. "N options set for Hover" counts the rows any element sets.
- The canvas draws each element with its own state values in `#sd-state-view`.

## How is a change written?
- `_sdStateWrite(fn)` runs the writer once per element on its own class, all in one undo step; an element without a custom style class gets a new one only when the change writes something for it (Reset to Normal or "Reset this state" never adds a class).

## What stays single-element only?
- Transition, Transform, the effects and the text's state rows (not drawn in the panel of several elements), and the states' lines in "Only what I changed" (`_sdStateReview()` reads one element).

## Where is it tested?
- `tests/designer_option_states_test.php`: `_sdStatesForAll()`, `readAll()`, `rowAll()`; not the panel or canvas.

Related: docs/memory/designer/designer-options-states.md, docs/memory/designer/custom-style.md

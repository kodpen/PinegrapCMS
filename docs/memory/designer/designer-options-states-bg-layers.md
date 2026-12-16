---
name: designer-options-states-bg-layers
description: The background layers list under a state for one element: the state's rule with !important, what the Gradient and Background blend rows keep, the empty line
---

## What does the list show under a state?
- Style tab, Color and background, "Background layers": for one element under Hover, Focus or Pressed the list is no longer dimmed. It shows the state's own layers, read from the state's rule on the element's custom style class (`PGOptionStates.bgRead()`), not Normal's.
- The state's rule counts as holding layers only with a `background-image` of its own; the Gradient row's `var(--bs-gradient)` is the row's value, not a list.
- With no layer in the state the list reads "No layer in this state; the Normal layers show." and "Add layer" starts the state's list.
- With several elements selected the list is not shown, as on Normal (`designer-options-states-several.md`).

## Where is it written?
- `PGOptionStates.bgWrite()` writes `background-image`, `-size`, `-position`, `-repeat`, `-attachment` and `-blend-mode` from `PGBgLayers.write()` into the state's rule, each with `!important`: Normal's layers are in the `style` attribute and would win otherwise. The Normal layers stay in the `style` attribute as before.
- Each change is one undo step through the core's `_sdStateWrite()` (the element gets its class the first time). Never `background-color` or the `background` shorthand: the state's Background Color row owns `background-color`.
- Taking every layer out keeps the Gradient row's image and a lone Background blend value (the Shadow and effect row's); a per-layer blend list goes.
- While the state holds layers the Gradient row is not drawn as set by them (the states part skips it: `byLayers`).
- The layers count as one row in "N options set for Hover" and ring Color and background (the `background-image` family in `FAMILIES` holds the size, position, repeat and attachment too).

## What does the canvas show?
- The state's view (`#sd-state-view`) draws the state's declarations with `!important`. A slider or a dragged stop previews on the element with `important` priority, over the view.

## What is left out under a state?
- The Focus control of a lone picture: under a state the picture has the plain "Position" row (the Focus control writes the `style` attribute).

## Where is it tested?
- `tests/designer_option_states_test.php` (`test_designer_option_states_bg_layers`): read, write, count, the rows' values kept. The panel was driven in a sandbox.

Related: docs/memory/designer/designer-options-bg-layers.md, docs/memory/designer/designer-options-states.md

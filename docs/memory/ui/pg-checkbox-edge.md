---
name: pg-checkbox-edge
description: The look's tick box .pg-checkbox draws its empty edge as a border, not an inset shadow, so the Workspace's focus rules (box-shadow: none) never leave a focused empty box undrawn (#16121)
---

## How is an empty `.pg-checkbox` drawn?
- A 1.5 px `border` in `--pg-fg-3` (`box-sizing: border-box`, 17 px, radius 6 px); ticked, the border turns transparent under the accent gradient (`background: … border-box`), so the size never changes.
- The keyboard's ring (`.pg-checkbox:focus-visible`, or the Workspace's outline) stands around the edge; the edge stays.

## Why not an inset shadow?
- Under `body.workspace` and every element whose id starts with `ws-`, `*:focus:not(:focus-visible)` and `*:focus-visible` set `box-shadow: none` (backend.src.css). An empty box that held the focus after a tap or a click had nothing drawn: on a Data table's Share window (`#ws-wt-shares`), Site access tab, a box just cleared vanished, only its name left (#16121, Android Chrome and desktop).
- `.pg-switch` keeps its inset shadow: its track is its background, which those rules leave, so only the faint inner shade goes while focused.

## What pins it?
- `tests/pg_checkbox_focus_test.php`: the focus rules clear `box-shadow`, `.pg-checkbox` draws a solid border and no inset shadow, no focus rule touches a border, a ticked box keeps its size.

Related: docs/memory/ui/look-type-and-recipes.md

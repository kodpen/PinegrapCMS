---
name: drawer-inset-drawing
description: The drawing of the floating drawer (plan panel-drawer-inset, 2026-12-12): where it is, what each board A to F shows, the measures a step copies (gap 12 and 8, corner 20, surface, foot)
---

## Where is the drawing?
- `ui/drawer-inset-drawing/`: `drawer-inset.html` with `drawer-inset-dark.jpg` and `drawer-inset-light.jpg`; `drawing.css` sits on top of `ui/look-sheet/sheet.css`. Removed once built.
- Every board has a numbered list beside it, one change a line. A yellow number on the board names the line. A worker's "Screen check" ticks each number of its step.
- The drawers' contents ("New shift", "Marketplace settings", "Privacy request", "Print a label") are examples; the measures are the rule.
- Where the plan's words and the drawing differ, the drawing wins.

## Which board shows what?
- A: today's drawer (gap 0, corner 0) and Bootstrap 6 as it ships (gap 16, corner 12), for the difference. Neither is built.
- C, step PD1: the panel's drawer from the right. The gap, the corner, the surface, the head, the body, the foot, the scrim, the width.
- D, steps PD2 to PD4: what sits at the corners. A tab strip, rows that run from line to line, a foot with a fill, cards inside, a save bar, heights.
- E, step PD1: a phone at 390 px. A drawer from the side and a sheet from the bottom.
- F: the corners side by side, what was weighed, and what the plan leaves out. There is no board B.

## Which measures does a step copy?
- Gap: 12 px on every side the drawer does not come from as well (top, right and bottom for a drawer from the right); 8 px under 576 px. A sheet from the bottom on a phone: 8 px left, right and bottom, the bottom adding `env(safe-area-inset-bottom)`.
- Corner: 20 px on all four, at every width (`--pg-radius-sheet`). A card inside: 14 px, 20 px from the drawer's line.
- Surface: the card's gradient (`--pg-surface-1` to `--pg-surface-2`), a 1 px line all round (`--pg-border-color-translucent`), the sheet's shadow (`--pg-shadow-sheet`): the report settings drawer's own rule today.
- Head: padding 16 12 6 20, title 17/650 in the Display cut, the close icon button at the right, no line under it; tabs carry the line.
- Body: the only part that scrolls, padding 10 20 14. Foot: a line above, padding 14 20, "Cancel" (ghost) before the filled main button at the right, no fill of its own.
- Width and height: what each screen sets, capped by the screen less the two gaps. Motion: Bootstrap's.

## What does board D ask of a drawer that was flush?
- A fill of a head, a foot or a row is cut by the drawer's corner; nothing paints outside it and a row gets no corner of its own.
- A save bar is the drawer's foot, never fixed to the screen's bottom edge.
- A part sized by the screen's height (`100vh`, `100dvh`) is sized by the drawer (`100%`): the drawer is 24 px shorter than the screen.

Related: docs/memory/plans/panel-drawer-inset.md, docs/memory/workflow/decisions-made-panel-21.md, docs/memory/ui/look-sheet-dialogs.md

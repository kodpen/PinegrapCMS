---
name: designer-custom-spacing-hunt
description: Bug hunt of the designer's spacing in a design without Bootstrap (Spacing box, canvas bands, layout lines, Measure): what was fixed, what read clean, what was left
---

## What did the hunt fix?
- The bands' screen size counts the canvas scrollbar (`designer-canvas-bands-custom.md`).
- A drag back to its start and a step past the scale keep the value (`designer-spacing-css.md`).
- Split copies the class's screen-size rules (`custom-style.md`).

## What read clean?
- `PGSpacingCss` read, write, shorthands, the moved inline value, the style attribute where a custom style is off, `change()` over several elements and a new class per element.
- The CSS host's commit (one undo step, the design lock only when User Styles change), the stylesheet check's size test, the bands' auto start and Escape.
- The layout lines' content box and grid columns (`pg_canvas_guides.js` `contentBoxCheck()`, `contentLayout()`); Measure has no Bootstrap path.

## What was left?
- The CSS box names its sides Start and End but writes `margin-left` and `margin-right` (physical, as decided in CD1): on a right-to-left page Start is drawn and written on the left.
- A side held inline moves into the base rule; a larger size's rule for that side then wins where the inline value had beaten it (decided in CD1).

## Why do those two steps keep the value?
- Before the hunt a drag released where it began wrote a scale step in place of 10px or var(--gap), and ArrowUp on a 64px padding wrote 3rem (smaller), ArrowDown on a -1rem margin 0. `PGSpacingCss.step()` now returns the value for no travel and past the scale's end.

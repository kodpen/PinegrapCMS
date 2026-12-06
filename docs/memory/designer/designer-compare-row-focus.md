---
name: designer-compare-row-focus
description: Compare's "What changed" rows by keyboard and mouse: the focus after a row is chosen, the open row that closes, and the outline's tag at the picture's top
---

## Where does the focus go when a row is chosen?
- Choosing a row draws the list again. When the focus was in the list, it goes to the same row or name in the new list; on a narrow window, which swaps back to the pictures, to the foot's "What changed · N" (`refocus()` in `style_designer_compare.js`, #13148). Before, it fell to the page and Tab started at the window's first control.

## Does an open row close?
- Yes: the open row chosen again closes, with its outlines (`PgCompareLook.nextChosen()`, #13148); its chevron and `aria-expanded` had promised it. A name of the open row goes to its element; the row chosen again from a name goes back to all its elements.

## Where does an outline's tag stand?
- Over the element; within 18 px of the picture's top it goes inside the outline (`PgCompareLook.tagInside()`, class `.sd-cmp-mark.is-in` in `style_designer.css`), as the picture's box (`overflow: hidden`) cut it off for a header at the top (#13148).

Related: docs/memory/designer/designer-compare-what-changed.md

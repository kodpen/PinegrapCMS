---
name: bug-hunt-areas-designer-accessibility-style-guide
description: Bug hunt of the designer's Accessibility view part and the Style guide model (2026-12-08, #14382): four faults fixed, one issue opened, what read clean, what is left
module: design_style_guide
---

## Which area was it?
- `designer-accessibility-style-guide` of `bug-hunt-areas-10.md`: `assets/js/style_designer_accessview.js` (the part `accessview`) and `includes/fn/design_style_guide.php` (the Style guide's model), with `tests/designer_a11y_view_test.php` and `tests/design_style_guide_test.php`. PR #14382.

## What was fixed?
- Style guide: a size or line height written without its leading zero (`.875rem`, `.8em`, `line-height: .95`, as a minifier writes them) was dropped, so an own class sized so was missing from the Type block and a built-in kept its default size.
- Style guide: a `{` or `}` inside a quoted string (a `content` text, an SVG written into a `url()`) opened or ended a block, so the rules after it were lost or the rule itself was skipped. Braces are now looked for with strings blanked; a string left open ends at its line, as in the browser.
- Accessibility view: Tab in the "See as" menu closed it and sent the focus past the view to the editor's right column tab; the focus goes back to the menu's button first, so Tab moves on from there (to the pill's "Turn off" while a filter is on).
- Accessibility view: the pill's "Turn off" was removed under the focus, which fell to the editor's page; the focus moves to the card's "See as" (the button, or the narrow bar's select).

## What was read and found clean?
- The model's colours, contrast pairs, type scale, spacing (sizes are rem or px only, so the multiples never meet `em`), shape, controls, components and their page counts; own classes' case, their merge and the cap of twelve.
- The part's card (counts, foot sentences, fold, the narrow bar, focus kept on a redraw), the marks of each kind and their placing, the tip, the fault's card, the reading at rest and during an in-place edit, the listeners added and taken away, "See as" kept across a page change and ended by a hide.

## What is left?
- #14385: in Turkish the card's "See as" label breaks onto three lines beside a long filter name and spills out of its 32 px row; the fix lies in `assets/css/style_designer.css`, outside the area.
- A stylesheet that sets the root size (`html { font-size: 62.5% }`) still gets rem rows in px on a 16 px root, as `design-style-guide-model.md` states; changing it is a behaviour question, not taken here.
- The two focus fixes were seen on a sandbox (new design in the visual editor, view on, 1440 and 390 px, no console error); before them, Tab went to the right column's tab and "Turn off" left the focus on the page's body.

Related: docs/memory/designer/accessibility-view.md, docs/memory/designer/design-style-guide-model.md, docs/memory/workflow/bug-hunt.md

---
name: bug-hunt-designer-accessibility-style-guide
description: Bug hunt of the Accessibility view's part and the Style guide's model (2026-11-29, PR #12458): three Type block faults fixed, what read clean
module: design_style_guide
---

## What was the area?
- `assets/js/style_designer_accessview.js` and `includes/fn/design_style_guide.php` (area `designer-accessibility-style-guide` of `bug-hunt-areas-10.md`). Both had a hunt on 2026-11-26: `bug-hunt-accessibility-view.md`, `designer/bug-hunt-style-guide-theme.md`.

## What did it fix? (all in the Style guide's Type block, `pg_style_guide_text_styles()`)
- `.Lead { font-size: 3rem }` (or `.H1`, `.Display-1`) showed Lead at 3rem, "changed in the stylesheet", while the page's `.lead` stays 1.25rem: the selector was lower-cased before matching. A class matches the built-in only in lower case now; `.Lead` is an own class.
- An own class whose weight or line height stood in another rule than its size lost them (`.big{font-size:2rem} .big{font-weight:700}` showed no weight); a rule without a size was skipped. A class's rules merge now, the later winning.
- With `body { font-size: 18px }`, Small read 14 px and an own `em` class counted on the Base size variable. `em` counts on the stylesheet's text size now; the text's own `em` on the 16 px root.
- Tests: `tests/design_style_guide_test.php`. The model now: `designer/design-style-guide-model.md`.

## What was opened as an issue?
- None.

## What read clean?
- The Accessibility view: `show()` on the same canvas only reads again (the core keeps `body` across a draw, `innerHTML` only); a new canvas document ends the old view and keeps "See as"; the narrow bar's selects, the card's focus kept across a reading, the menu's keys, the pill.
- An assumed heading (`role="heading"` with no level) never carries a fault, so its tag needs no "skips".

---
name: bug-hunt-areas-page-transitions
description: Bug hunt of page transitions (2026-12-08): Page transition, Keep across pages and pg_page_scroll.js; three fixes and what read clean
---

## Which area was it?
- "Page transitions": the part `pagetrans` (`assets/js/style_designer_pagetrans.js`, its values `assets/js/pg_page_transition.js`), the page entry of the variables file (`pg_design_page_transition_*()` in `includes/fn/design_variables.php`), the page-only save, and `assets/js/pg_page_scroll.js` with `pg_page_scroll_inject()`. Area line in `bug-hunt-areas-12.md`; the PR is the one titled "Bug hunt — page transitions".

## What was fixed?
- A menu with an entrance effect (Interactions, load or view) and "After scrolling" vanished once the page was scrolled: the swap rewrote the whole class list from the one read before `pg_fx` added `pg-fx-armed`, and the head style hides an entrance target without it. `scrolledSwap()` swaps only the drawn and the scrolled classes (`tests/designer_nav_scroll_test.php`).
- "Keep across pages" could not be switched off when the element's Custom style held `view-transition-name` twice or after a comment: `PGPageTrans.withName()` takes every declaration out, and `nameOf()` reads one after a comment.
- The figure's "Play" used plain `ease` for an Easing left at Default, while the site follows the look's `--pg-ease`: it reads the look's easing from the canvas (`lookEase` on `_sdPageTransHost()`), as it did the duration.

## What was read and found clean?
- `pg_design_page_transition_css()` in Chromium: the `@view-transition` rule inside the no-preference block is parsed, and a navigation between two pages carrying it plays (`pagereveal` has a transition that finishes).
- The clean twins, the file head read back (`fromCss()`), the page-only merge and its readers (`_sdVarsInputModel()`, `setModel()`), the Variables tab's reset and import keeping `page`, the names list, the duplicate warning and the loop dimming.
- `pg_page_scroll.js`: Back to top (show distance, focus to the top, reduced motion), the progress bar, the scrollspy start, the inject pattern and its Preview twin.

## What is left?
- Nothing opened as an issue.

---
name: explorer-menu-tree-touch
description: The File Manager's and Catalog Manager's tree in the main menu on a touch screen: rows of 44 px and branch arrows of 32 px under (pointer: coarse), why (a tap on the 15 px arrow left the page)
module: explorer_side
---

## How big are the tree's rows and arrows on a touch screen?
- Under `@media (pointer: coarse)` in `assets/css/backend.src.css`: `#menu .pg-explorer-side .tree-row` at least 2.75rem (44 px) high, `.tree-toggle` 2rem (32 px) square. A mouse keeps the 24 px rows and 15 px arrows.
- The rule reaches both trees in the menu: the links tree of `explorer_side.js` and the explorer's own pane moved in on `view_folders.php` (its `#explorer_tree_pane .tree-row` rule is weaker than `#menu .pg-explorer-side .tree-row`).
- The empty spacer of a row without children is a `.tree-toggle` too and grows with the arrows, so labels stay in line.

## Why?
- Bug hunt (2026-12-09): on a phone a row is one link the width of the panel with a 15 x 15 px arrow beside it. A tap meant to open a branch landed on the link and left the page for that folder; opening a branch took several tries.
- Test: `tests/explorer_side_test.php` (`test_explorer_side_tree_has_finger_sized_arrows_on_touch`).

Related: docs/memory/ui/explorer-menu-tree.md, docs/memory/workflow/bug-hunt-areas-explorer-side.md

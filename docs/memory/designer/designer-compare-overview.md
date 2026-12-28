---
name: designer-compare-overview
description: Start file for the designer-compare-* files: what the Compare window is, what opens it, its parts by their labels, which file holds what, how a part is added
---

## What is it?
- The visual designer's Compare window: two versions of a page as pictures of the whole page (the Look tab) and as a line diff of their markup (the Code tab), with "What changed", the list of the reader's changes, beside the pictures. Nothing is written; view mode has it.
- Sides: `now` (the tab's tree, "Draft"), `live` (the page on the site), `rev:<no>` (a revision), or a tree handed to it (an Assistant proposal's After).

## What opens it?
- "Compare with the live page": the tab menu, the command palette and the Publish sheet's icon (`designer-compare-what-changed.md`); a new version's tab compares with the page it replaces (`designer-new-version-phone-compare.md`).
- History's row and the Activity tab, with side choosers and "Load this revision" (`designer-compare-look-tab.md`).
- An Assistant proposal, as a given side (`designer-compare-given-side.md`, `designer-proposal-compare.md`).

## Which file holds which part?
- The window, the pictures (`compare_render`), the slider, Side by side, the width, the foot, "Load this revision": `designer-compare-look-tab.md`.
- The change reader `PgCompareChanges` (matching, kinds, order, sentences): `designer-compare-changes.md`; what it never compares and how a text's words are read: `designer-compare-reader-skips.md`.
- What changed inside a placed component, and a page whose settings alone changed: `designer-compare-placed-components.md`.
- "What changed" and its rows, the outline, the narrow window: `designer-compare-what-changed.md`; the focus after a row is chosen and the outline's tag: `designer-compare-row-focus.md`.
- The Code tab: `designer-compare-code-tab.md`.
- The drawings: `designer-compare-live-drawing.md` (L1-L3, L6), `designer-compare-live-list-drawing.md` (L4-L6).
- The last bug hunt, what read clean and what was left: `designer-compare-hunt.md`.

## Where is the code?
- Designer part `compare` (`includes/designer_parts/compare.php`): `assets/js/pg_compare_changes.js` (the reader), `assets/js/pg_compare_look.js` (`PgCompareLook`, the pure rules), `assets/js/style_designer_compare.js` (the window). The core keeps `_sdCompareOpen()`, `_sdCompareLive()`, `_sdRevisionOpenCompare()` and the line diff.
- The server: the `compare_render` case of `includes/panel/designer.php`.

## How is a part added?
- A rule the window follows goes into `PgCompareLook` as a pure function with its test in `tests/designer_compare_look_test.php`; a change the reader finds, into `PgCompareChanges` with `tests/designer_compare_changes_test.php`. Every sentence is in the window's `texts()` through `_sdT()`.
- A change to what the window draws is opened on a sandbox: `StyleDesigner.aiBridge().compare(opts)` opens it from the browser's console; a `pageId` of a standard page gives server pictures with element ids.

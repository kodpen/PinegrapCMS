---
name: designer-frame-stacking-and-tabs
description: The Page Design Studio's frame at 1440 px: which layer the page strip's menus, the splitters and the size badge stand in, how a column's tabs keep their words, the code editor's find bar
---

## Which layer do the page strip's menus stand in?
- `.sd-toolbar.sd-toolbar-tabs` is a stacking context of its own (`z-index: 12`), under the column splitters (`.sd-panel-resize-handle`, 20), the docked panels (60) and the size badge (200). A menu's own z-index counts inside the strip only.
- While a menu of the strip is open (`:has([data-bs-toggle="menu"][aria-expanded="true"])`) the strip is lifted to 210. Not always: closed, it would stand over the editor's fixed windows drawn in the body.
- Symptom (#20957, PR #20999): the splitter ran through "Add Page"'s menu and a press on it dragged the column.

## Where is the size badge hidden?
- Under `body.sd-proto-on` (`_sdCanvasBarMode()`): the Prototype view (30) covers the canvas, not the badge (200), so "864 × 67" stayed over the view's right column.

## How do tabs keep their words?
- `_sdTabsFit(holder, words)` marks a tab holder `sd-tabs-tight` while one of its words would be cut; the stylesheet then draws the tabs not open as icons, the word in the tip. It measures, as a word's length is the language's. Used by the left column (Components, Shared, System) and the Prototype view's side panel (Links, Comments, Flows).
- A new tab row that can hold a long word: give each tab an icon and a `title`, call it once after the tabs stand in the holder, and add the holder's `.sd-tabs-tight` rules.
- In the side panel the hidden word stays in the page (clipped, not `display: none`), so a screen reader still hears "Comments 2".
- The Options tabs (`.sd-otabs`, drawn anew at each selection) are not measured: they are as wide as their words and drop their icons once all three carry a count.

## What does Ctrl+F open in a code editor?
- The facade's own bar (`_searchPanel()`, `assets/js/pg_code_editor.js`, given to the engine as `createPanel`), in every place the editor is used: field, previous, next, Aa, ab, .*, All, close; a second row Replace, Replace All, hidden while read-only. One row where it fits, two (60 px) in the Studio's HTML quarter, 327 px wide.
- The engine's own panel was 148 of the quarter's 156 px there and covered the match it had found.
- The labels are the engine's phrases (`pg_code_editor_phrases()`, `_sdCodePhrases()`), their first letter raised by the bar. The keys stay the engine's (`runScopeHandlers(…, 'search-panel')`); the bundle is not rebuilt.

## Where is the test?
- `tests/designer_frame_faults_test.php`; the bar in `tests/code_editor_test.php`.

Related: docs/memory/designer/designer-right-column.md, docs/memory/designer/designer-sticky-panel-layout.md, docs/memory/designer/code-view-tab-search.md

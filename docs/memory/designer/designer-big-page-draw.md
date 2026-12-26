---
name: designer-big-page-draw
description: How the designer draws a big page without freezing: lists read a depth at a time, one parent index a draw, widgets' records drawn together; the figures (#20960)
---

## In what order does the canvas pass lay out the lists?
- `_sdFxLoopAreas()`, the last step of `_sdCanvasFidelityPass()`: every `.sd-loop-area` of one depth is read (`_sdFxLoopArea()`), then all are written (`_sdFxLoopWrite()`, only where a style differs), the outer depth before the inner. A read after each write restyled the canvas once a list.
- Never one flat read of all: where wrappers are see-through (a design on its own framework) the inner list's layout parent is the outer list, and takes what the same pass wrote on it.
- `_sdFxGhostImageSizes()` runs once all are laid out.

## Why does a draw hold a parent index?
- `findParent()` walks the tree. `buildNodeEl()` asks it for each node and each ancestor (is it inside a component, `lockedAncestorOf()`), and a bound value asks through `_sdAnyParent()`; a node inside a widget misses the page's whole tree first. The index existed only while something was dragged.
- `_parentIndexHeld(draw)` keeps one for the length of a draw: `renderCanvas()`, `_sdCanvasRedrawNode()`, `renderTree()`. What runs in it moves, adds or removes no node; `saveState()` drops the index, and the tree is walked again.

## Why are widgets' records drawn together?
- Each listing widget asks for its records on its own and each answer drew the whole canvas again: eight draws on opening. `_sdGhostsDraw()` draws when no answer is on its way any more, or 1 s (`_SD_GHOST_WAIT`) after the first one not drawn yet.

## What are the figures?
- Sandbox Chromium 1440x900, unminified script, main thread blocked in long tasks (50 ms or more), median of three runs (315 blocks: two); before / after. The big page: the fixture and four Store pages, 4,128 blocks, 41 lists, 8 of them in a list.

| ms | 4,128 blocks | 315 blocks |
|---|---|---|
| Opening | 15,362 / 3,221 | 520 / 472 |
| Longest task of the opening | 1,690 / 868 | 146 / 145 |
| One duplicated block | 3,833 / 1,930 | 285 / 288 |
| Undo | 3,579 / 1,605 | 166 / 161 |
| Selection | 345 / 230 | 91 / 86 |
| Typed character | under 50 / under 50 | under 50 / under 50 |
| Leaving the typed text | 80 / 77 | under 50 / under 50 |

- A page of 212 blocks: opening 475 / 405 ms, the rest under 50 ms before and after.

## How was the canvas compared?
- The old and the new pass in one session, classes and inline styles of every canvas element, 1,280 and 375 px, freshly drawn and resized: 57 shipped templates (228 pages) and pages made for it (a list in a list, in a grid, the paging line, a nowrap row, a design on its own framework): no difference, and each indexed parent was the walked one.

## What is left?
- A duplicated block still draws the whole canvas (`designer-incremental-canvas.md`). The rest is spread: about 0.2 s each for the style passes after the wrapper classes and after the toolbar spots, the link marks (`_sdLinkMarksDraw()`) and the size badge's layout, 0.1 s for `_pgTabsFit()`. The `indexOf` lookups of the pass did not show in the profile.

Related: docs/memory/designer/designer-performance.md, docs/memory/designer/designer-canvas-redraw-paths.md

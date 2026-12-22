---
name: widget-copies-on-canvas
description: Two copies of one system widget on a page: which copy a click on the canvas or in the Overview means, the path of placements that tells it, what reads it, what does not
---

## Why does the designer need to know the copy?
- Copies of a widget, or of a shared component, draw one shared layout: an element in them is one node with one id, on the canvas once a copy. Only the placement's own options (style, classes, name, "This placement") differ.
- Symptom fixed (#17713): a click in the second copy framed the element in the first, and the widget switch selected the first placement, so a margin went to the wrong copy. Clicking the same element in the other copy moved nothing.

## How is the copy known?
- `_sdCopyAt` in `style_designer.src.js` (block "Which copy of a widget"): the page and a path, the placements around the element last picked, the outermost first, each `{ id, sid }`. A component placed twice draws its inner widget under one id, so the outer placement is needed too.
- Kept by capture listeners before the selection: click, right click and a press on a form control on the canvas; click, right click and the arrow keys in the Overview.
- It stays until another pick, and only counts on its page. A copy since deleted matches nothing: the first one is taken, as without a pick.

## What reads it?
- `_findCanvasEl()` (frame, toolbar, scroll), `_sdTreeRowOf()` (the Overview's row) through `PGWidgetSwitch.nearest()`; `_sdPlacementOnPage()` through `PGWidgetSwitch.placement()`, so the widget switch, "Select the widget", deleting the widget from its part and what is placed beside a widget mean that copy.
- A canvas or an Overview drawn whole marks the node in every copy; `_sdCopyOneCanvas()` and `_sdCopyOneTree()` leave the mark in one.

## What does not?
- Compare side by side: a click in the mirror finds the first copy on the canvas (`_sdSideSelect()`).

## Where is it tested?
- `tests/designer_widget_switch_test.php`.

Related: docs/memory/designer/widget-switch-in-options.md, docs/memory/designer/designer-find-node-for-el.md

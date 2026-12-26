---
name: workspace-flows-canvas-strip-narrow
description: The flow canvas's Canvas tools strip under 480 px of canvas width (More menu) and its width limit at every width: 8 px inside the canvas, one scrolling line, the map above it
---

## What does a narrow canvas show?
- Architect (2026-12-05): by the canvas's own width (`ui.stage`, `STRIP_NARROW` 480 px, `stripNarrow()`; a `ResizeObserver` redraws the strip when it crosses), under 480 px the strip has its narrow shape `.wsf-strip-narrow`: Undo, Redo, a divider, the percent, Fit, a divider, Tidy as an icon button (word as tooltip), More (`bi-three-dots`, "More canvas tools", `fl_strip_more`). About 246 px: it fits a 320 px phone.
- More (`stripMore()`) is the look's menu (`pg-menu`, `data-bs-placement="top-end"`, opening upwards): Zoom in, Zoom out, Data threads (checked row), Add a note (`fl_note_add_row`, while the draft may change), Map (checked row). Checked rows are `menuitemcheckbox` with `aria-checked`, `.selected` and Bootstrap's `.menu-item-check` tick (`stripPressed()`). Esc closes it and gives the focus back to More (Bootstrap's menu keys).
- A reader: the percent, Fit, More (Zoom in, Zoom out, Data threads, Map).

## How is the strip kept inside the canvas?
- `.wsf-strip` is `left: 8px; right: 8px; width: fit-content; max-width: calc(100% - 16px); margin-inline: auto`: never wider than the canvas less 8 px a side, at every width. Beside the side card (768 px up) `right: 342px` centres it in what is left.
- The tools sit in `.wsf-strip-row`, one line that scrolls sideways from the first tool with no scrollbar drawn (a long translated word), as a screen's tools row on a phone (`ui/screen-toolbar-phone-rows.md`). More stands after the row, outside it, so the scrolling row does not clip its menu.
- More open lifts the strip over the map (`.wsf-strip:has(> .wsf-strip-more.show)`, z-index 6).
- The map stands above the strip (`bottom: 68px`, 16 + 44 + 8; the wide shape on touch 76px, 16 + 52 + 8) on the narrow shape and whenever the strip reaches under it: `stripWatch()` watches the strip's own place (an `IntersectionObserver`, no list of events) and marks `.wsf-strip-lift` when it starts less than 196 px (16 + 172 + 8) from the canvas's left (#20142). Before, the wide strip's left end ran under the map there.
- Touch: the buttons stay 28 px with the 2 px gap; 40 px ones would not fit the narrow shape on a 320 px phone, so the finger's target is as high as the strip (`ui/touch-press-area.md`). The wide shape on touch is 52 px: it holds the layout's segments, 44 px high under a finger (`ui/segment-strip-phone.md`), and beside the open side card it ends 8 px before it (`max-width: calc(100% - 350px)`), its row scrolling (#20077).

## Why?
- Issue #13685: on a 360 px phone the strip (about 398 px with the edit tools, centred by `translateX(-50%)`, no width limit) was cut at both ends of the 336 px canvas and could not be scrolled. Architect (2026-12-05): nothing the strip does is taken away; the tools used less go under a menu, as the shared document head does on a phone.

## Where is it tested and shown?
- `test_workspace_flows_canvas_strip_narrow_shape` (Node): both shapes for an editor and a reader, More's rows in order, the checked rows. `test_workspace_flows_canvas_strip_width_limit_css`: the width limit, the scroll, the map above the narrow strip.
- Design examples, "Canvas tools" (`pg_look_examples_canvas_tools_pattern()`): the wide strip beside the narrow one on a 320 px canvas, More open.

Related: docs/memory/workspace/workspace-flows-canvas-tools.md, docs/memory/ui/screen-toolbar-phone-rows.md

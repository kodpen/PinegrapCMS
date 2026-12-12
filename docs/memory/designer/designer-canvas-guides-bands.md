---
name: designer-canvas-guides-bands
description: The spacing bands and handles over the designer canvas (CG3 #11568, part bands), in every design: when they show, what a change writes, the core's host, the first-use line, the figures
---

## What does the operator see?
- One selected element: its margin as a hatched amber band outside the frame, its padding as a plain teal band inside; each band's edge is a white pill handle (22 by 6 px, the same at every zoom). A side with no spacing has a faint handle on the frame's edge (inner ones one handle inside), so spacing starts from nothing.
- Dragging a handle steps that side through the spacing scale (0 to 5), the element following on the canvas, the value beside the pointer ("5 48 px", "4 24 px · top and bottom"). Shift adds the opposite side, Alt all four, as the Spacing box. Escape during a drag puts it back.
- Tab reaches a handle; its axis' arrows step it (outer grows outwards, inner inwards); Enter or leaving writes, Escape puts it back.
- First use: one line under the canvas bar, "Drag the edge of a tinted band…", with "Got it"; kept as the tour tip `canvas-guides` (`PGDesignerTour.tipSeen()`, `pg.designer.<user id>.tour`), so CG2's Measure shares it.

## When are there no bands?
- Nothing or several selected, the root, Prototype open, an element being dragged (the part hides on the canvas's `dragstart`), view mode, or a node `_sdPanelLockReason()` refuses (a content editor's closed parts, a closed shared component): the frame only.
- "Canvas guides" off in the View menu (`_sdGuidesOff()`, `designer-canvas-guides-lines.md`): no bands, no handles.

## What does a change write?
- A design without Bootstrap writes CSS, its label pixels only (`designer-canvas-bands-custom.md`).
- Bootstrap: what the Spacing box writes, `PGSpacingBox.write()` with `B.sides(side, shift, alt)`, through `_sdSpBoxHost()`'s commit (one `saveState()`, `_sdRenderNode()`), one undo step per drag or key change.
- For the screen size the canvas shows: `PGCanvasBands.sizeFor(canvas width)` (xs below 576 … xxl from 1400), not the Spacing box's own chooser.
- Start: `designer-canvas-bands-drag-start.md`. While dragging, the element carries the value inline (`!important`), taken off before the commit.

## How is it built?
- Pure: `assets/js/pg_canvas_bands.js` (`window.PGCanvasBands`): `layout(box, margin, padding, k, rtl)` bands and handles, `growth()`, `keyStep()`, `reach()`, `labelAt()` (flips at the layer's edge), `sizeFor()`; tests `tests/designer_canvas_bands_test.php`.
- Part `bands`: `assets/js/style_designer_bands.js`, bundle `style_designer_bands.min.js` = `pg_canvas_bands.js`, the part. Its first-use line's state comes with the part `tour` (#11646).
- A source sits in one bundle only (`tests/js_bundles_test.php`): `PGSpacingBox` comes with the part `spacing`, loaded first (`_sdPartLoad('spacing').then(…)`), read late; `pg_canvas_guides.js` is Measure's part `guides` (CG2 #11570), so the bands keep their own `scale()` and `nearestStep()`. CG4 kept the two parts apart; its column handles and equal gaps live in this part (`designer-canvas-guides-columns.md`). Handed to every editor (`designer_screen.php`).
- Core (`// ── Spacing bands` in `style_designer.src.js`): `_positionSizeBadge()` (selection, render, scroll) and an empty-selection `renderStatusBar()` call `_sdBandsSoon()` (#11939), one rAF, then `_sdBandsDraw()`: the `spacing` part, then `_sdPartCall('bands', 'draw', [_sdBandsHost(node)])` or, once loaded, `_sdPartApis.bands.hide()`. `_sdBandsGeo()`: the layer's place, as the link marks read it.
- The layer `.sd-cgb-layer` sits in `.sd-canvas-wrapper` (z-index 21, clicks pass through but on handles). While hidden the part holds no listener; shown, only the canvas area's scroll and the canvas's `dragstart`.

## What was measured?
- Chromium sandbox (CD2 #15237), 1,500 cards, canvas 1114 px, 120 moves of a margin handle: a draw 0.2 ms. Custom design: frames median 16.7 ms, worst 16.8 (60 fps). Bootstrap (`.card` flex boxes): median 16.7, p95 50, worst 83 ms (relayout below).

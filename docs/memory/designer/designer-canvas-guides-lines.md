---
name: designer-canvas-guides-lines
description: Layout lines (Shift+G) and the View menu's "Canvas guides" switch (CG5 #11623): Bootstrap's container, or a custom design's own content box and grid; what the switch turns off
---

## What do layout lines draw?
- Shift+G on the editor or the canvas draws the page's container (two dashed accent edges), its twelve columns' content (accent tint) and the gutters between them over the whole canvas height, until Shift+G again or Escape. Nothing selected is needed.
- The container is the first `.container` / `.container-{sm…xxl}` on the canvas with a width, with its own paddings and `--bs-gutter-x`; a page without one gets Bootstrap 5.3's container for the canvas width (540, 720, 960, 1140, 1320; full width below 576), centred, gutter 1.5rem.
- In a design without Bootstrap (`!_sdUsesBootstrap()`, CD3 PR #15206) they draw the page's own content box instead: the first centred element, in document order from `<body>`, whose `max-width` keeps it under the canvas width; its two edges and a dotted centre line (`.sd-gl-mid`). Without one, the canvas edges and their centre. Columns only where that element is a CSS grid, from its computed tracks, gap and `justify-content`, inside its border and padding.
- A grid's `justify-content: left` / `right` are sides, not start / end, also on a right-to-left page.
- The walk looks into a full-width, `display:contents` (the editor's see-through wrappers) or centred-without-max-width element and passes by an inline, replaced, hidden, fixed or absolute one, or a narrower one off centre, with its children. The element found is kept for that canvas width until the canvas is drawn again.
- They follow the bar's screen size, zoom and Fit: redrawn after a canvas draw (`_sdGuidesSync()`), after `_sdPlaceSelectedChrome()` (zoom, fidelity pass) and on the canvas' scroll and resize.
- Not offered in Prototype, in a text field, or while "Canvas guides" is off. Escape inside a text being typed, a dialog, or while a spacing or column handle is changed (it puts the handle's value back, PR #12003) is left alone.

## What does "Canvas guides" do?
- A switch row of the canvas bar's View menu (`#sd-vb-guides`), on by default; off is kept per browser in `localStorage` `pinegrap_designer_canvas_guides` = `0` (`_sdGuidesOff()`, `_sdGuidesSet()`).
- Off: no spacing bands or column handles (`_sdBandsDraw()`), Alt does not measure (`_sdGuidesOne()`), the layout lines go and Shift+G does nothing. The badge counts it while on.
- Under it two plain lines, not buttons, name the keys: "Measure: point at another element" Alt, "Layout lines" Shift+G; dimmed while the switch is off (CSS sibling rule). The Shortcuts window lists both; the command palette has "Toggle Canvas guides" and "Toggle Layout lines".

## How is it built?
- Pure: `PGCanvasGuides.containerWidth(width)`, `layout(page, opts)`, and for a design without Bootstrap `contentBoxCheck()`, `gridTracks()`, `contentLayout()` in `pg_canvas_guides.js` (tests in `tests/designer_canvas_guides_test.php`).
- Part `guides` (`style_designer_guides.js`): `lines(host)` / `linesOff()`, layer `.sd-gl-layer` in `.sd-canvas-wrapper` (z-index 20, under Measure's), never in the canvas page. Listeners (Escape, both windows' resize, the canvas scroll, a size observer on the canvas area for a docked panel, PR #12003) only while the lines show.
- Core section `// ── Canvas guides: the switch and the layout lines` in `style_designer.src.js`; the key through `_sdLinesKey(e)` in the canvas and editor key handlers. Tests: `tests/designer_guides_part_test.php`, `tests/designer_canvas_bar_test.php`.

## What was left unchecked?
- CD3 (#15206): a moved classic style (`legacy`) not opened; a content box wider than the 854 px canvas area seen in the unit tests only (zoom 0.5), not on screen.

## What was measured?
- See the PR #11623 body for bundle sizes. No browser run: nothing is drawn while the pointer moves; while the lines are off no listener or timer is added (one `localStorage` read per bands draw and per Alt check).

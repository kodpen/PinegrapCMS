---
name: panel-zoom-and-landmarks
description: The panel can be pinch zoomed except the Page Design Studio: what each surface with a gesture of its own does about it, and the names of the panel shell's landmarks
---

## Can the panel be pinch zoomed?
- Yes. The viewport tag of `output_header()` carries no `user-scalable=no` (WCAG 1.4.4; architect 2026-12-29). Before, Chrome on Android obeyed it and iOS did not.

## What still forbids zooming?
- The Page Design Studio: `initZoomBlock()` in `style_designer.src.js` writes the tag again with `maximum-scale=1.0, user-scalable=no`, so WCAG 1.4.4 stays open on that screen.
- Left so: its fields are 12px, and without a maximum-scale an iPhone would be expected to zoom in at every field tapped (not tried on a real one). It needs an answer of its own, the field sizes on a phone first.
- No other panel script and no other PHP file writes the lock.

## How does a surface with two fingers of its own keep them?
- By `touch-action` on its own area, one that leaves `pinch-zoom` out; the viewport tag does not come back.
- `.pgc-viewport` (Flows canvas, Prototype view): `none`.
- `.ws-ctl-port` (conversation timeline): `pan-y`; on the rail `.ws-ctl-rail .ws-ctl-port`: `none`.
- `.pgie-stage` (image editor) and `.pgl-overlay` (picture viewer): `none`.
- A new surface that reads two fingers takes the same, and a line in `tests/panel_zoom_landmarks_test.php`.

## Which surfaces have no two-finger gesture?
- The board's timeline, the list tables' long press (a second finger drops it) and the drag grips: the page zooms under two fingers there. The designer's canvas has none either; its screen is still locked.
- No panel screen draws a Leaflet map (`pg_map.js` runs on published pages).

## What should a zoomed person expect?
- Over a full screen area with `none` (the viewer, the editor's stage) two fingers do not zoom the page back out; the editor's own bars still do. iOS behaved so before, as it ignored the tag.

## What are the shell's landmarks?
- `nav#menu` is "Main menu", `nav#header` is "Top Bar" (`aria-label`, translated).
- `#footer` has `role="contentinfo"`, only when it prints a line: the product's (not with a private label) or the AI agent guide's (every signed-in screen with a menu). It stays a `div`: styles target `#footer`.

## How is a pinch tried without a phone?
- Headless Chrome with a throwaway profile, driven over its debugging port: two points in `Input.dispatchTouchEvent`, then read `visualViewport.scale` and the surface's own size (2026-12-29: all five surfaces held, plain areas zoomed).
- Not with `--disable-gpu`: no touch reaches the page and two fingers zoom it over any `touch-action`. One fresh tab a surface.
- On the rail a finger inside the window over the part on screen drags that window, so a pinch zooms only with both outside it.

Tests: `tests/panel_zoom_landmarks_test.php`.

Related: docs/memory/ui/site-by-touch.md, docs/memory/ui/panel-top-bar-phone.md

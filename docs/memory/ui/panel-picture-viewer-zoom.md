---
name: panel-picture-viewer-zoom
description: Panel picture viewer (pg_lightbox.js): zoom measured from the fitted size, pans by drag and arrow keys, Left/Right change the picture only at the fit, a resize keeps the zoom, stale loads dropped
---

## How do zoom and pan work?
- `scale` is against the natural size; `fitScale` (contain fit, at most 1) is the lower bound and the baseline: `isZoomed()` is `scale > fitScale * 1.01`. Wheel, `+`/`-`, the toolbar buttons and a pinch clamp to `[fitScale, MAX_ZOOM]` (6x natural); double-click toggles between the fit and `fitScale * DBLCLICK_ZOOM` (2.4).
- Zoomed: a drag pans in every direction, and the four arrow keys pan a tenth of the stage (Shift: a third) through `panBy()` and `clampPan()`, so `+` then the arrows reach every part of the picture without a pointer.
- At the fitted size a horizontal drag over 60 px (or a fast flick) and Left/Right change the picture; Up/Down do nothing. The Previous/Next buttons always change it.
- `showImageAt()` sets `fitScale = 1` with `scale = 1` while the next picture loads, so quick arrow presses keep changing pictures instead of counting as zoomed.
- `applyTransform()` keeps the `pgl-zoomed` class (zoom-out cursor) in step, also after a wheel or keyboard zoom.
- A drag sets `pgl-dragging` beside `pgl-grabbing`: the stylesheet drops the 0.2 s transform ease for it, so a zoomed picture follows the pointer.
- Each picture asked for gets a number (`loadSeq`); a load or error of an earlier one changes nothing, so a slow picture never replaces a newer one after a quick Next.
- A resize, full screen (F) or a turned phone runs `refit()`: the loaded picture is fitted again without a reload; a zoomed one keeps its zoom and the point at the stage's centre.
- Keys with Ctrl, Cmd or Alt are left to the browser (find, page zoom, history back); bare keys and Shift are the viewer's.

## What did it fix?
- The baseline used to be 1:1 (`MIN_ZOOM = 1`) while a large photo opens at its fit (below 1): the first wheel notch in or out, `+` or a pinch jumped straight to 1:1, Zoom out at 1:1 did nothing, at 1:1 a drag counted as a swipe (the overflowing top and bottom could not be reached, a sideways drag changed the picture), and the arrow keys always changed the picture, dropping the zoom.
- Pinned by `tests/lightbox_zoom_test.php`; checked headless in Chromium with a 1200x1200 picture on a 1366x700 window (wheel, `+`/`-`, arrows, Shift+arrow, drag, double-click, quick Right presses).
- Hunt #17421: a zoomed drag eased 0.2 s behind the pointer (the script set `pgl-grabbing`, the stylesheet waited for `pgl-dragging`); a slow picture loading after a quick Right showed under the next one's counter; a resize or F dropped the zoom and blinked the picture; Ctrl+F toggled full screen and Ctrl+plus zoomed the picture instead of the page. Pinned by `tests/lightbox_load_test.php` and `tests/lightbox_zoom_test.php`.
- Focus and closing rules: `panel-picture-viewer-focus.md`.

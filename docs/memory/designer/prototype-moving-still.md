---
name: prototype-moving-still
description: While the Prototype view pans, zooms or is dragged its pictures stand still and no class or --pgc-zoom changes until the gesture ends (graph canvas viewport begin/end/moving); why and the figures
---

## What happens while the view moves?
- The graph canvas viewport (`viewport()`, `assets/js/pg_graph_canvas.js`) has a gesture state: `begin()`, `end()`, `moving()`. A pan drag (or a drag on a fixed frame) begins on its first move past 4 px and ends with its pointer or a cancel; a pinch begins at `pinchStart()` and ends when a finger lifts; the wheel begins on its first turn and ends `WHEEL_REST` (150 ms) after its last; `destroy()` ends one.
- While it runs only the layer's transform, the grid and the zoom label change. The layer is promoted with an inline `will-change: transform`, taken off at the end.
- `--pgc-zoom` and `pgc-far` keep their values while it runs; `end()` calls `apply()` once more, which writes them. A zoom by key, Fit or Zoom to a frame is no gesture and writes them at once; an unchanged `--pgc-zoom` on the same viewport is not written again.
- The Prototype view's `sd-proto-farthest` (below 15 %) also waits: the zoom label's setter skips it while `_sdProtoMoving()`.

## Why no class while moving?
- Measured on a 100-page design: any class added to or taken off the viewport or the layer, even one no rule names, cost about 90 ms of style recalculation; a new `--pgc-zoom` about 70 ms. An inline style on the layer (transform, will-change) costs nothing measurable.
- So a `pgc-moving` class was tried and dropped: it made every gesture start and end a long frame. Crossing 15 % or `far` (0.35) during a zoom made one each before the toggles waited too.
- During the gesture the far labels scale with the layer and the names keep their far or near look; both snap when it ends.

## What does the Prototype view do meanwhile?
- `_sdProtoMoving()` asks `_sdProto.canvas.view.moving()`. While true `_sdProtoPicPump()` starts no picture, `_sdProtoPicSoon()` schedules no refill and `_sdProtoZoomSoon()` does not set the marks' reach again. The intersection observer still notes the boxes coming near.
- The core's last `apply()` reads the view through the adapter's `view()`, which calls `_sdProtoPicSoon()` and `_sdProtoZoomSoon()` again: the refill (300 ms later) and the reach follow the end.
- A picture's box (`.sd-proto-pic`) is `contain: layout paint style`. It already clipped (`.sd-proto-thumb` overflow hidden), so nothing drawn changed.

## What did it change (PR #15665, same machine as prototype-speed-measure.md)?
| Pages | Pan longest ms / over 50 / wheel events | Zoom longest ms / over 50 / wheel events | Zoom style ms |
|---|---|---|---|
| 20 | 16.8 / 0 / 150 (before 16.8 / 0 / 151) | 16.8 / 0 / 141 (before 50 / 0 / 104) | 709 (2,595) |
| 50 | 16.8 / 0 / 149 (16.8 / 0 / 145) | 33.4 / 0 / 132 (117 / 32 / 58) | 748 (3,167) |
| 100 | 33.2 / 0 / 141 (83 / 4 / 108) | 33.4 / 0 / 131 (217 / 31 / 31) | 730 (3,286) |
- Opening is unchanged (#15660's part). The figures with all the speed changes in: prototype-speed-results.md.

## Tests?
- `tests/graph_canvas_test.php` (`test_graph_canvas_zoom_written_when_the_move_ends`, the pointer test's moving state) and `tests/proto_hotspots_test.php` (`test_proto_hotspots_view_pictures_wait_while_moving`).

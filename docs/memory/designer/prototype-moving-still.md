---
name: prototype-moving-still
description: While the Prototype view pans, zooms or is dragged, its pictures stand still and --pgc-zoom keeps its value until the gesture ends (graph canvas viewport begin/end/moving, pgc-moving)
---

## What happens while the view moves?
- The graph canvas viewport (`viewport()`, `assets/js/pg_graph_canvas.js`) has a gesture state: `begin()`, `end()`, `moving()`. A pan drag (or a drag on a fixed frame) begins on its first move past 4 px and ends with its pointer or a cancel; a pinch begins at `pinchStart()` and ends when a finger lifts; the wheel begins on its first turn and ends `WHEEL_REST` (150 ms) after its last.
- While it runs the viewport carries `pgc-moving`; the layer gets `will-change: transform` only then (`backend.src.css`), as a lasting promotion keeps a large layer's memory for nothing.
- `--pgc-zoom` is not written while it runs: `end()` calls `apply()` once more and writes it then. A zoom by key, Fit or Zoom to a frame is no gesture and writes it at once; an unchanged value on the same viewport is not written again.
- `pgc-far` still toggles at once when the zoom crosses `host.far`.

## Why?
- PVS1 (`prototype-speed-measure.md`) showed zooming spends 55-70 % of its time on style recalculation: every zoom step changed `--pgc-zoom`, restyling everything under the viewport (the far labels sized `calc(12px / var(--pgc-zoom))`), and starved the wheel input.
- During the gesture the far labels scale with the layer; they snap to their screen size when it ends.

## What does the Prototype view do meanwhile?
- `_sdProtoMoving()` asks `_sdProto.canvas.view.moving()`. While it is true `_sdProtoPicPump()` starts no picture, `_sdProtoPicSoon()` schedules no refill and `_sdProtoZoomSoon()` does not set the marks' reach again. The intersection observer still notes the boxes coming near.
- The core's last `apply()` reads the view through the adapter's `view()`, which calls `_sdProtoPicSoon()` and `_sdProtoZoomSoon()` again: the refill (300 ms later) and the reach follow the end.
- A picture's box (`.sd-proto-pic`) is `contain: layout paint style`: a frame loading or resizing restyles and lays out nothing outside it. Its box already clipped (`.sd-proto-thumb` overflow hidden), so nothing drawn changed.

## Tests?
- `tests/graph_canvas_test.php` (`test_graph_canvas_zoom_written_when_the_move_ends`, the pointer test's moving state) and `tests/proto_hotspots_test.php` (`test_proto_hotspots_view_pictures_wait_while_moving`).

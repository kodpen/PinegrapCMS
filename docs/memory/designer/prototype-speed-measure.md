---
name: prototype-speed-measure
description: The Prototype view measured on designs of 20, 50 and 100 pages before any speed change (#15611): opening, panning, zooming, pictures alive, memory, main-thread time by kind; how to run it again
---

## How is it measured?
- On a sandbox (`tools/setup_sandbox.sh`): `php tools/prototype_speed/fill.php` makes the designs "Prototype speed 20", "50" and "100" (pages `proto-speed-<size>-<nnn>`, `tools/prototype_speed/pages.php`: header, hero with a picture, three cards, long text, footer, about 2,400 px tall, 13 links each to other pages of the design). Run again it finds them and clears their editor locks.
- `node tools/prototype_speed/measure.js --out=<dir outside the repo>` opens each design, clicks Prototype, waits for the pictures, then sends the wheel for 5 s (pan) and Ctrl+wheel for 5 s (zoom, 1 s in, 1 s out), each event awaited, at most one per 16 ms. Writes `results.json`.
- The pan and the zoom start at the opening zoom (Fit). Since #15688 no picture lives below 15 %, so at 100 pages they move a map of sketches; to pan among live pictures, zoom in first.
- Frames are `requestAnimationFrame` gaps; "where" is main-thread self time from a Chromium trace (script, style, layout, paint, parse, other). Memory: editor JS heap, documents in the tab, the whole browser's RSS.
- Where (2026-12-15): headless Chromium in a 4-core cloud container, no GPU, 1440 x 900. Paint and RSS are higher than on a desktop with a GPU; compare runs on the same machine only. Two runs agreed within about 10 %.

## What did opening cost?
| Pages | First frame drawn | Pictures near the view loaded | Pictures alive | Main thread: script / style / layout / paint / parse ms |
|---|---|---|---|---|
| 20 | 170-220 ms | 0.7-0.8 s | 20 | 200 / 250 / 60 / 70 / 30 |
| 50 | 240-260 ms | 1.7-1.9 s | 48 (cap) | 490 / 580 / 160 / 190 / 80 |
| 100 | 335 ms | 3.7-4.4 s | 48 (cap) | 1,160 / 1,290 / 370 / 360 / 160 |
- The map itself is quick; the time is the pictures: building each page's document (script), then styling and laying out up to 48 full 1,280 x 1,600 pages.

## What did panning cost (5 s)?
| Pages | Frames | Median / 95th / longest ms | Over 50 ms | Wheel events taken | Main thread: script / style / layout / paint |
|---|---|---|---|---|---|
| 20 | 301 | 16.7 / 16.7 / 16.8 | 0 | 150 | 250 / 560 / 215 / 365 |
| 50 | 301 | 16.7 / 16.7 / 16.8 | 0 | 140 | 290 / 615 / 260 / 665 |
| 100 | 265-282 | 16.7 / 33.3 / 83-117 | 1-2 | 112 | 605 / 885 / 375 / 1,060 |
- At 100 pages the long frames are pictures loading as new pages come near (parse 110 ms, script 600 ms); paint grows with the frames alive.

## What did zooming cost (5 s)?
| Pages | Frames | Median / 95th / longest ms | Over 50 ms | Wheel events taken | Style ms |
|---|---|---|---|---|---|
| 20 | 226-233 | 16.7 / 33.4 / 50 | 1 | 90 | 2,700 |
| 50 | 141 | 16.7 / 83.4 / 100-117 | 44-46 | 49 | 3,280 |
| 100 | 100 | 16.7 / 150 / 167 | 28 | 28 | 3,550 |
- Zoom is the slow part: style recalculation takes 55-70 % of the 5 s at every size while script, layout and paint stay small; long tasks up to 180 ms; the input is starved (28 of about 300 wheel events taken at 100 pages).
- `apply()` (`pg_graph_canvas.js`) then wrote `--pgc-zoom` on the viewport at every zoom step, which restyled everything under it; since #15665 it is written when the gesture ends (prototype-moving-still.md). A pan leaves it unchanged and moves only the layer's transform: smooth to 50 pages.

## Memory?
- 20 pages: heap 18 → 30 MB, 48 documents, RSS 690 → 920 MB after opening. 50: 20 → 38 MB, 76-84 documents, RSS 790 → 995 MB. 100: 20 → 61-68 MB, 171-191 documents (dropped pictures not yet collected), RSS 800 → 1,150 MB after opening and 1,340-1,470 MB after zooming.

## What came of them?
- They pointed at the style cost of `--pgc-zoom` during a gesture first, then at opening at 100 pages (3.7-4.4 s to the pictures); the map's own draw was cheap. The changes and the figures after: prototype-speed-results.md.

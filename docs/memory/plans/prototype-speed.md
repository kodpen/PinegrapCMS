---
name: prototype-speed
description: Plan (owner 2026-12-15): the Page Design Studio's Prototype view made fast on a design of many pages; measured first, then the cuts the figures point at; the steps
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2400): "tasarım stüdyosunda prototip ekranı çok kasıyor ora içinde gelişmiş ayrı bir tur yap".
- Nothing new is drawn and no behaviour of the view changes but for PVS3's sketch far away. Every step keeps K1 to K9 of `designer/prototype-view-rules.md` and the view's tests.

## What is known before measuring?
- A page's picture is a live frame of the real page (`_sdProtoPicMake()`, `assets/js/style_designer.src.js`): 1,280 by 1,600 px, scaled down, sandboxed and stilled (`PIC_FRAME`, `pg_proto_hotspots.js`). Frames share the editor's main thread.
- `SD_PROTO_PIC = { loading: 6, alive: 48, margin: 200 }`: up to 48 frames alive at once whatever the zoom; a box near the view joins the queue (`_sdProtoPicWatch()`), the farthest is dropped by the cap.
- A pan or a zoom writes one transform on the layer and `--pgc-zoom` on the viewport (`apply()`, `pg_graph_canvas.js`); nothing in the stylesheet promotes the layer or contains a frame's box.
- A stored screenshot stays out: a picture is the real page (`workflow/decisions-made-product-35.md`).

## Steps (claim as `[plan:prototype-speed] PVS<n> — <topic>`)
- PVS1 (M) Measure, changing nothing on screen: a script under `tools/` that fills a sandbox design with 20, 50 and 100 pages and a headless browser run that opens the view, pans and zooms for five seconds each. `designer/prototype-speed-measure.md` gets, per size: time to the first drawn view, the longest and the median frame while moving, frames alive, memory, and where the time goes (script, style, layout, paint).

- PVS2 (M) after PVS1: moving. While a pan, a zoom or a drag runs the pictures stand still: the layer is promoted only for the move, a picture's box is contained, no picture starts loading and the refill waits for the end, `--pgc-zoom` is written when the gesture ends. Bar: with 100 pages no frame longer than 50 ms while moving, or the figure PVS1 shows is reachable, said in the PR.

- PVS3 (M) after PVS2: how many pictures live. The cap follows the zoom (fewer when each is large, none below 15 %, where a frame shows its sketch and only the start, the selected and the pointed frame are named). A dropped picture goes back to its sketch at once.

- PVS4 (M) after PVS1: opening. Only if PVS1 shows it costs: a page's document is built in idle slices after the first paint, the widgets of the pages near the view are asked for in one request, and the documents are kept while the design is open.

- PVS5 (S) after PVS2 to PVS4: Close-out, by the architect: the figures before and after in `designer/`, this plan deleted.

## What may change after PVS1?
- PVS2 to PVS4 are the cuts the code points at. PVS1's figures decide their order; the architect rewrites or strikes a step in one docs PR before it is given out.

## Open questions (asked when the step is claimed)
- None.

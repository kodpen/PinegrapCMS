---
name: prototype-speed-results
description: Prototype view speed on 20, 50 and 100 pages: why, each PR and its file, the figures before and after all the changes (opening, frames while moving among live pictures, memory), the 50 ms bar met
---

## Why was the view made faster?
- Owner (2026-12-15, agent channel message 2400): "tasarım stüdyosunda prototip ekranı çok kasıyor ora içinde gelişmiş ayrı bir tur yap".
- Nothing new was drawn and nothing the view does changed but the sketch below 15 % (#15688); each change kept K1 to K9 (prototype-view-rules.md) and the view's tests.
- A stored screenshot stays out: a picture is the real page (`workflow/decisions-made-product-35.md`). The live frames were made cheaper instead.

## Which PR changed what?
- #15611 the measure, `tools/prototype_speed/`: prototype-speed-measure.md. #15660 opening: prototype-picture-opening.md. #15665 moving: prototype-moving-still.md. #15688 pictures alive by zoom: prototype-pictures-alive.md. #15915 the bug hunt after them.

## Where were the figures measured?
- Headless Chromium without a GPU, 1440 x 900, a 4-core cloud container. "Before" is #15611's run (prototype-speed-measure.md). "After" is one run of two passes on 2026-12-17, `development` with all the changes in (#16085, issue #16074); ranges cover both passes. A desktop with a GPU was never measured.
- After: the run clicks the bar's Zoom In until pictures live (above 15 %), then pans and zooms. 20 pages open at 39 %, 50 at 23 % (no click); 100 open at Fit, 12 %, with no picture alive, and move at 17 % with 48.

## Opening?
| Pages | First frame drawn, before / after | Pictures near the view loaded, before / after | Alive after |
|---|---|---|---|
| 20 | 170-220 / 132-140 ms | 0.7-0.8 / 0.54-0.58 s | 20 |
| 50 | 240-260 / 170-188 ms | 1.7-1.9 / 1.33-1.35 s | 48 |
| 100 | 335 / 247-271 ms | 3.7-4.4 s / none at Fit | 0 |
- 100 pages: the 48 pictures load 3.7-4.4 s after the first Zoom In (about 1.3 s of it the tool's pauses and the 300 ms refill): the cost opening had before, now paid on the first zoom in past 15 %. Not a moving figure.
- Main thread opening after, script / style ms: 135-141 / 184-203, 332 / 434-457, 209-273 / 184-192 (before 200 / 250, 490 / 580, 1,160 / 1,290).

## Moving (5 s pan, 5 s zoom)?
| Pages | Before: pan / zoom, longest ms, over 50 | After, among live pictures: median, longest ms, over 50 |
|---|---|---|
| 20 | 16.8, 0 / 50, 1 | 16.7, 16.8, 0 / 16.7, 16.8, 0 |
| 50 | 16.8, 0 / 100-117, 44-46 | 16.7, 16.8, 0 / 16.7, 16.8, 0 |
| 100 | 83-117, 1-2 / 167, 28 | 16.7, 16.8, 0 / 16.7, 33.3, 0 |
- Zoom wheel events taken, before / after: 90 / 151, 49 / 150, 28 / 147-149. Zoom style ms: 2,700 / 483-492, 3,280 / 520-522, 3,550 / 605-699. Paint is now the largest kind at 100 pages (772-938 ms).

## Memory after?
- 100 pages: heap 29-30 MB at Fit (8-11 documents, RSS 869-874 MB), 50-52 MB with 48 pictures (108-113 documents, 1,151-1,156 MB), RSS 1,314-1,472 MB after zooming. 50: 38-48 MB, 63-78 documents, 1,000-1,023 MB. 20: 30 MB, 50-52 documents, 931-943 MB.

## Was the bar met?
- Bar: with 100 pages no frame longer than 50 ms while moving. Met among live pictures with every change in: longest 16.8 ms panning, 33.3 ms zooming, none over 50, no long task (2026-12-17).

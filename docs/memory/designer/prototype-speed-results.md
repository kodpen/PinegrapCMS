---
name: prototype-speed-results
description: The Prototype view's speed at 20, 50 and 100 pages after all the speed changes, moved among live pictures, beside the figures from before; the bar holds
---

## Which run, where?
- 2026-12-17, `development` after #15611, #15665, #15688, #15660 and #15915; issue #16074. Headless Chromium 158 in a 4-core cloud container, no GPU, 1440 x 900: the machine of `prototype-speed-measure.md`. Two runs; ranges are both.
- The tool zooms in with the bar's Zoom In until pictures live (above 15 %) before it pans and zooms. 20 pages open at 39 %, 50 at 23 %: no click. 100 open at Fit, 12 %, no picture alive; two clicks give 17 % and 48 pictures.

## Is the bar held?
- Yes. 100 pages, among 48 live pictures at 17 %: no frame longer than 50 ms while moving, longest 16.8 ms panning and 33.3 ms zooming, no long task. The #15665 figure (33.2 ms, before #15688 and #15660) was the last one among live pictures.

## Opening?
| Pages | First frame drawn | Pictures near the view loaded | Alive | Before any change |
|---|---|---|---|---|
| 20 | 132-140 ms | 0.54-0.58 s | 20 | 170-220 ms, 0.7-0.8 s |
| 50 | 170-188 ms | 1.33-1.35 s | 48 | 240-260 ms, 1.7-1.9 s |
| 100 | 247-271 ms | none at Fit | 0 | 335 ms, 3.7-4.4 s (100 loaded) |
- 100 pages, zoomed in to 17 %: the 48 pictures near the view loaded 3.7-4.4 s after the first Zoom In (about 1.3 s of it the tool's pauses and the 300 ms refill). Not a moving figure; it is what opening cost before, now paid on the first zoom in.
- Main thread opening, script / style / layout / paint / parse ms: 20: 135-141 / 184-203 / 40 / 55-59 / 19 (before 200 / 250 / 60 / 70 / 30); 50: 332 / 434-457 / 111-114 / 153 / 52 (490 / 580 / 160 / 190 / 80); 100: 209-273 / 184-192 / 17-22 / 17-22 / 0 (1,160 / 1,290 / 370 / 360 / 160, with pictures).

## Moving (5 s each)?
| Pages, zoom | Pan median / 95th / longest ms, over 50, wheel | Zoom median / 95th / longest ms, over 50, wheel |
|---|---|---|
| 20, 39 % | 16.7 / 16.7 / 16.8, 0, 150 | 16.7 / 16.7-16.8 / 16.8, 0, 151 |
| 50, 23 % | 16.7 / 16.7 / 16.8, 0, 151 | 16.7 / 16.7-16.8 / 16.8, 0, 150 |
| 100, 17 % | 16.7 / 16.7-16.8 / 16.8, 0, 150-151 | 16.7 / 16.7-16.8 / 33.3, 0, 147-149 |
- Before any change (`prototype-speed-measure.md`, at Fit): pan longest 16.8 / 16.8 / 83-117 ms; zoom 50 / 100-117 / 167 ms with 1, 44-46 and 28 frames over 50 ms; zoom wheel events taken 90 / 49 / 28.
- Zoom style ms: 483-492 / 520-522 / 605-699 (before 2,700 / 3,280 / 3,550). Paint is now the largest kind at 100 pages: 772-906 panning, 860-938 zooming.

## Memory?
- 100 pages: heap 21-22 MB before, 29-30 at Fit (8-11 documents, RSS 869-874 MB), 50-52 with 48 pictures (108-113 documents, 1,151-1,156 MB), 39-42 after zooming (56-60 documents, 1,314-1,472 MB). 50: 38-48 MB, 63-78 documents, RSS 1,000-1,023 MB after opening. 20: 30 MB, 50-52 documents, 931-943 MB.

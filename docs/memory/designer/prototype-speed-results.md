---
name: prototype-speed-results
description: Prototype view speed on 20, 50 and 100 pages: why, each PR and its file, the figures before and after (opening, longest and median frame, pictures alive, memory), the 50 ms bar met
---

## Why was the view made faster?
- Owner (2026-12-15, agent channel message 2400): "tasarım stüdyosunda prototip ekranı çok kasıyor ora içinde gelişmiş ayrı bir tur yap".
- Nothing new was drawn and nothing the view does changed but the sketch below 15 % (#15688); each change kept K1 to K9 (prototype-view-rules.md) and the view's tests.
- A stored screenshot stays out: a picture is the real page (`workflow/decisions-made-product-35.md`). The live frames were made cheaper instead.

## Which PR changed what?
- #15611 the measure, `tools/prototype_speed/`: prototype-speed-measure.md. #15660 opening: prototype-picture-opening.md. #15665 moving: prototype-moving-still.md. #15688 pictures alive by zoom: prototype-pictures-alive.md. #15915 the bug hunt after them: prototype-view-hunt.md.

## Where were the figures measured?
- Each PR's own run of `measure.js`: headless Chromium without a GPU, 1440 x 900, a 4-core cloud container. A PR's before and after are one container; two PRs' figures are not one run, so each is read with its PR. A desktop with a GPU was never measured.

## Opening (after it settled)?
| Pages | Before (#15611) | After (#15688, with #15660 and #15665 in) |
|---|---|---|
| 20 | first frame 170-220 ms; 20 pictures in 0.7-0.8 s, 20 alive; heap 30 MB, 48 documents, RSS 920 MB | 20 alive; heap 29 MB, 48 documents, RSS 1,007 MB (its own before: 30 MB, 50, 918 MB) |
| 50 | 240-260 ms; 1.7-1.9 s, 48 alive; 38 MB, 76-84 documents, 995 MB | not measured |
| 100 | 335 ms; 3.7-4.4 s, 48 alive; 61-68 MB, 171-191 documents, 1,150 MB | at Fit (12 %) none loads, 0 alive; 33 MB, 8 documents, 831 MB (its own before: 100 in 4.4 s, 48 alive, 63 MB, 191, 1,174 MB) |

## Moving (5 s pan, 5 s zoom)?
| Pages | Before (#15611): pan / zoom, longest ms and frames over 50 | #15665 alone (its own before) | #15688 |
|---|---|---|---|
| 20 | 16.8, 0 / 50, 1 | 16.8, 0 / 16.8, 0 (16.8, 0 / 50, 0) | 16.8, 0 / 16.8, 0 |
| 50 | 16.8, 0 / 100-117, 44-46 | 16.8, 0 / 33.4, 0 (16.8, 0 / 117, 32) | not measured |
| 100 | 83-117, 1-2 / 167, 28 | 33.2, 0 / 33.4, 0 (83, 4 / 217, 31) | 16.8, 0 / 16.8, 0 |
- Median frame: 16.7 ms for pan and zoom at every size before; not recorded after (never above the longest). Zoom at 100 pages in #15665's pair: wheel events taken 31 → 131, style 3,286 → 730 ms.
- After the zoom at 100 pages (#15688): 44 alive, RSS 1,029 MB (its own before 48, 1,245 MB).
- Since #15688 the run at 100 pages moves from Fit, where no picture lives: its 16.8 ms is a map of sketches. Panning among 48 live pictures is #15665's 33.2 ms.

## Was the bar met?
- Bar: with 100 pages no frame longer than 50 ms while moving. Met: #15665 33.2 ms pan and 33.4 ms zoom, none over 50, two more runs agreeing; with all three changes in (#15688) 16.8 ms.

## What was never measured after?
- 50 pages after #15688; the first drawn frame and the pictures' load time at every size; medians; the main-thread split but zoom style. One `measure.js` run on a sandbox gives them (prototype-speed-measure.md); it needs a Linux sandbox with MariaDB and Playwright (issue #16074).

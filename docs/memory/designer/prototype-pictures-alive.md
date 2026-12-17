---
name: prototype-pictures-alive
description: How many page pictures the Prototype view keeps alive: a cap that follows the zoom (fewer when each is large, none below 15 %, at most 48), applied when a move ends; #15688's figures
---

## How many pictures live?
- `PGProtoHotspots.picAlive(k, view, max, margin)`: as many frames as can stand within the observer's margin (200 px) of the stage's viewport in layout()'s grid (248 wide plus the 96 gap; the 44 head, the picture's box and the gap high), one more column and row for those cut by the edges, at most `SD_PROTO_PIC.alive` (48).
- Below `PIC_FAR` (0.15) none: every frame shows its sketch and, with `sd-proto-farthest`, only the start, the selected and the pointed frame are named (prototype-far-and-states.md). A zoom that is no number gives none.
- Seen on a 1440 x 900 window (stage about 1,120 wide): 36 % gives 48, 108 % gives 24; on 390 x 844, 99 % gives 16.

## When is it applied?
- `_sdProtoPicMax()` reads it at the view's zoom and the viewport's client size. `_sdProtoPicCap()` drops past it, farthest from the view's centre first, the page opened whole never (prototype-page-whole.md).
- When a move ends (and on a zoom by key, Fit or Zoom to a frame) `_sdProtoPicSoon()` caps at once (in a microtask, once the core has written the layer's transform: its `apply()` reads the view first, and a cap there after Zoom to a frame dropped the pictures nearest the frame by the old view's centre; bug hunt #15915), then refills to the same cap 300 ms later; while a gesture runs nothing changes (prototype-moving-still.md). A picture that loads calls the cap too.
- `_sdProtoPicPump()` starts none while the cap is 0, so a design opened at Fit below 15 % builds no frame until zoomed in.

## What did it change (same container as prototype-speed-measure.md)?
- 100 pages, opened at Fit (12 %): before 100 pictures loaded in 4.4 s, 48 alive, heap 63 MB, 191 documents, RSS 1,174 MB; after none loaded, heap 33 MB, 8 documents, RSS 831 MB. After the 5 s zoom: 44 alive, RSS 1,029 MB (before 48, 1,245 MB).
- 20 pages: unchanged (Fit is above 15 %, 20 alive). No frame over 50 ms while panning or zooming, before or after.

## Tests?
- `tests/proto_hotspots_test.php`: `test_proto_hotspots_pictures_alive_follow_the_zoom` (the counts) and `test_proto_hotspots_view_pictures_alive_by_zoom` (the view's wiring).

---
name: prototype-view-hunt
description: Bug hunt of the Prototype view after the speed changes #15660, #15665 and #15688 (PR #15915): the three fixes and what read clean
---

## What was fixed?
- A picture whose widget request failed was cached without its widgets and stayed so until its markup changed; now it is not cached (`_sdProtoPicMake()`, `show(doc, keep)`).
- The cap of pictures alive ran inside the graph canvas's `apply()`, which reads the view before it writes the layer's transform: after Zoom to a frame or Fit it ordered the boxes by the old view's centre and dropped the pictures nearest the new one. `_sdProtoPicSoon()` now caps in a microtask, once per call that moved the view (prototype-pictures-alive.md).
- A page's picture drew its comments widget with the open tab's comment settings; it now sends its own tab's (prototype-page-picture.md).

## What read clean?
- The gesture state of the graph canvas viewport: begin and end for pan, fixed-frame drag, pinch, wheel rest, `cancel()` and `destroy()`; pointer capture and `pointercancel` end a pan.
- The batches: `picBatches()` and `picBatchHtml()` read each answer by its place, the server's `pg_designer_preview_batch()` keeps every place up to 12; the asks of an old drawing are answered null and their picture is thrown away; a picture dropped by the cap while its request is out takes the same answer when made again, so nothing is asked twice.
- Leaks on close: the observer, the refill and settle timers, the idle build (it checks the drawing and the open state), the frames, the reach's animation frame.
- The cache cannot show another page's picture: it is keyed by frame id and the key holds the markup, the widget request and light or dark.

## Tests?
- `tests/proto_hotspots_test.php`: `test_proto_hotspots_view_failed_widgets_not_cached`, `test_proto_hotspots_view_cap_after_the_view_is_written`, `test_proto_hotspots_view_picture_comment_settings_of_its_page`.

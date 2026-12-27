---
name: prototype-picture-opening
description: The Prototype view opening a large design (#15660): the pictures' markup built in idle slices, their widgets asked for in batches of twelve, what is kept while the design is open
module: designer
---

## Why was opening changed?
- #15611 (`prototype-speed-measure.md`): at 100 pages the pictures near the view took 3.7-4.4 s, the map 335 ms; building each page's document was the largest script part. The Clinic check (`prototype-picture-check-numbers.md`) had one `preview_widgets` request a tab, 23 ms each, on 40 of 41 pages.

## How are the documents built now?
- After the map is drawn, `_sdProtoPicPrep()` builds each picture's markup (`_sdProtoPicRaw()`, the `generateHTML()` call) in `requestIdleCallback` slices (50 ms timeouts where there is none), nearest the view's centre first (`PGProtoHotspots.picPrepOrder()`), one a slice at least and more while over 8 ms of idle time is left.
- A page without widgets also gets its whole document into `_sdProto.pics.cache`, so the picture coming near only makes its frame.
- The markup is kept in `pics.prep` for that drawing of the map (`pics.gen`); `_sdProtoPicInput()` reads it or builds it. A new drawing (Read the links again, an arrow drawn, Tidy up) builds again; closing the view or a new drawing stops the slices.

## How are the widgets asked for?
- `_sdProtoPicWidgets()` gathers the pictures started together and `_sdProtoPicAsk()` sends them in one `preview_widgets_batch` request: `batch`, each entry the single request's `page_id`, `widgets` and `comment_settings`. The pictures still waiting near the view whose markup is built fill it up to `PIC_BATCH` (12), so their answers are there when they start.
- The server (`includes/panel/designer.php`) reads the batch with `pg_designer_preview_batch()` (at most 12, each keeps its place) and draws each entry as a single page is, with the page's own access, no "Preview as" and no node marks; it answers `batch`, one widget map per entry. `picBatchHtml()` reads a picture's by its place.
- An answer is kept for the picture in `pics.ahead` for that drawing, so a picture dropped by the cap and made again asks nothing; a failed request is forgotten and drawn without widgets, as before.
- `preview_widgets` (one page, answering `html`) is unchanged: the Preview and the canvas use it. The batch is a clean sub action open to the content roles as `preview_widgets` is (`includes/fn/page_cache.php`, the content allow-list).

## What is kept while the design is open?
- The pictures' documents (`pics.cache`, by frame, its key the markup, the widget request, light/dark and the theme file's address) as before; the view's state lives as long as the editor's page.

## What was checked how?
- `tests/proto_hotspots_test.php` (`picBatches()`, `picBatchHtml()`, `picPrepOrder()`) and `tests/designer_preview_stored_widget_test.php` (`pg_designer_preview_batch()`). Not measured in a browser on its own; the time to the pictures was never measured after it (prototype-speed-results.md).

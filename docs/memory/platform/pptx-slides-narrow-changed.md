---
name: pptx-slides-narrow-changed
description: The .pptx Slides tab in a narrow view, a file saved over while open (stamp, changed), pictures it cannot show told, and the wrap's speed on very long text (bug hunt 2026-12-04)
module: office_pptx_slides
---

## When does the strip go under the slide?
- When the view is narrower than 48rem: `.office-slides-view` is the container `pgslides` and `@container pgslides (max-width: 47.98rem)` holds the column-reverse rules. Before 2026-12-04 it was a `@media (max-width: 767.98px)`, and in the File Manager's 330 px Details pane on a wide screen the slide was a sliver beside the strip.
- The strip's width in the side-by-side form: `office-pptx-slides-strip.md`.

## What if the file is saved over while its preview is open?
- `pg_office_pptx_slides_drawn()` answers `stamp` (`pg_office_pptx_stamp()`, the file's md5). The view asks each slide's pictures with it (`slidePictures(n, done, stamp)`; both doors pass `stamp` on).
- `pg_office_pptx_slide_pictures($path, $slide, $stamp)` answers `changed: true` and no pictures when the file is no longer that one; the view shows once "This presentation was changed after it was opened. Open it again to see the new version." and draws the slide without pictures.
- Before, the new file's pictures were pointed at the old slide's layers by id: another picture in another box, or none.

## Which pictures does the line over the slides count?
- Besides the mapper's report, `pg_office_pptx_slides_drawn()` adds to `picture` ("Pictures that could not be read") each picture whose part is no png, jpg, jpeg, jpe, jfif, gif or webp (an .emf logo, a .tif): the door never sends one.
- Not told: pictures past the 24 MB bound of an answer (`lost`), and a picture the browser cannot decode (the whole slide then shows "This slide could not be drawn.").

## Why is a very long text fast?
- `pg_pptx_canvas_wrap()` adds a line's width up a word at a time (`' ' . word` measured), so a measure must add up over its letters. Measuring the whole line again for every word kept 500 KB of 1 pt text on the largest board past PHP's 30 s limit, and the whole preview failed.
- `pg_pptx_canvas_text()` pushes a box's lines one by one: an `array_merge()` per paragraph took 13 s for 60,000 short paragraphs (0.1 s now).
- Tests: `tests/office_pptx_slides_test.php`, `tests/office_pptx_canvas_test.php` (`wrap_measures_each_word_once`).

Related: docs/memory/platform/office-pptx-slides-preview.md, docs/memory/platform/office-pptx-canvas-mapper.md

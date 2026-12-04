---
name: bug-hunt-areas-document-family-slides
description: Bug hunt of a .pptx drawn as slides in the preview (DF1 measure, DF2 Slides tab) on 2026-12-04: what it fixed, what read clean, what was left
---

## What was the area?
- The Slides tab of a .pptx preview (`platform/office-pptx-slides-preview.md`): `includes/fn/office_pptx_slides.php`, the picture door of `explorer_office_preview` and `ws_file_office`, `renderSlides()` in `pg_office_view.js`. DF1 (`platform/office-pptx-slides-measure.md`) added no code. The scene strip, Present's bar and the .pptx save were read by earlier hunts and left alone.

## What did it fix?
- In the File Manager's Details pane (330 px) on a wide screen the slide was a sliver beside the strip, cut and "1 / 5" broken over lines: the layout turned to a column only by the window's width. It now follows the view's own width (`@container pgslides`).
- A presentation saved over while its preview was open got the new file's pictures pointed at the old slides' layers (another picture in another box, or none). The picture ask carries the read's stamp; a changed file is told.
- A slide of very long text (500 KB at 1 pt on the largest board) kept the preview past PHP's 30 s limit, and 60,000 short paragraphs in one box took 13 s: the wrap measured the whole line for every word and the lines were merged per paragraph.
- An .emf or .tif picture left a blank with no word in the line over the slides; it is now counted as "Pictures that could not be read".
- Tests: `tests/office_pptx_slides_test.php` (`narrow_room`, `changed_since_read`, `unreadable_picture_told`), `tests/office_pptx_canvas_test.php` (`wrap_measures_each_word_once`).

## How was it walked?
- Without a sandbox: decks written by python-pptx (16:9 with pictures, 9:16, an empty deck, long text, 60,000 rows, 1 pt text) read by the real PHP through `php -S`, drawn by `pg_office_view.js` and the built editor bundle in headless Chromium at 1,280 and 390 px and in a 330 px box; the file swapped under an open view.

## What read clean?
- A deck with no slides (the text list's "The presentation has no slides."), a 9:16 deck (thumbs and stage in its ratio), empty slides, the door's view rights in both doors, the slide number checks, the keys, the Text tab and the redraw on resize.

## What was left?
- Pictures past the 24 MB bound of an answer (`lost`) and a picture the browser cannot decode (the whole slide then shows "This slide could not be drawn.") are not told apart.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/office-pptx-slides-preview.md, docs/memory/platform/pptx-slides-narrow-changed.md

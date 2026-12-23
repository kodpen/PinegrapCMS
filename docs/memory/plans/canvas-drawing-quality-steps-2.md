---
name: canvas-drawing-quality-steps-2
description: CQ5-CQ8 of plans/canvas-drawing-quality.md: "Take the words out" in the Artifact Canvas, pictures inside an imported SVG, a saved record's pictures, a picture with words into Files by the API
---

## What does CQ5 change?
- The panel of one imported SVG layer (`svgPanel()`), in the editor's own parts (`ui/image-editor-panel-parts.md`), top to bottom: when texts stand in the drawing a note, "13 texts in this drawing cannot be edited or translated."; under it Break apart's button row with "Take the words out" first and filled, "Break apart" quiet. Without texts the row holds Break apart alone, as today.
- After it one notice: "11 texts are layers now, 2 stayed in the drawing." The panel names those left, each with its reason, in a closed fold "Texts left in the drawing".
- A new action `svg_words` answers CQ3's layers for the layer's markup: one function on the server, no JavaScript twin. The browser knows where letters stand, so before asking it writes a part of a line in another colour as a text with its own x: the scene's title becomes two layers.
- Break apart sends its texts the same way, so they are text layers too. A text left by an older Break apart gets a row button "Make it a text layer".
- One undo step each. Screen check at 1440 and 390 px, light and dark: a drawing with words, one without, one where every text stays.

## What does CQ6 change?
- An SVG with pictures inside it (`data:`) is drawn on the stage, but a document holding it is never kept (CQ2), and an agent's is refused.
- Import takes each out as a picture layer in its place, the art cut around it as around a text. Its bytes go the way of a picture from this computer: a file of the site when the canvas is saved. The same picture twice is one file. PNG, JPEG, WebP and GIF; any other type is left out and named.
- An agent's SVG with one is still refused; the error says to send the picture with `POST /files` and to name its address in the `image`.
- Measured on a real blog drawing: 603 KB, 580 of them three pictures written as text (435 KB as files). Without them it is 24 KB, and 13 of its 15 texts become layers.

## What does CQ7 change?
- A page's save writes the waiting rows of the pictures in its code and sends their words to the languages set to "Translate on save" (`pg_picture_tr_page_saved()`). A picture in a record, such as a blog post, gets its row only at the first visit in another language, and its words are sent by nobody, as a visit opens no job.
- Every save that opens a record's translation job (`core/content-translation-record-save-jobs.md`), or a product's or group's (`content-translation-owner-save-jobs.md`), hands its texts to the same function: only what a page draws translated, only for the persons named there, never for a visitor.
- With "Translate on save" off the row alone is written, so the Translations screen shows the picture before anybody has opened the page.

## What does CQ8 change?
- `POST /files/drawings` (`files:write`, `dry_run`, an MCP tool): `name`, `description`, `width`, `height`, `background`, `file` (a picture of the site that fills the board), then `svg` (its words apart, CQ3) or `layers` (texts and shapes, as draw_picture takes them). It answers the file, `texts`, `texts_left` and `pending`.
- The writer is the second half of `pg_design_ai_picture_draw()` (`designer/assistant-draw-picture.md`), taken out so that both call one function. Folder and refusals are those of `POST /files`.
- Words laid over a `file` alone keep that file's format, as an opened photo does in the editor: a 50 KB render with nine words is a JPEG of 68 KB; the bare render as a PNG is 731 KB.
- What the server cannot draw waits for an open panel page, as a language's picture does (`core/picture-text-auto-panel.md`).

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/core/picture-text-auto-rows.md, docs/memory/ui/image-editor-import.md

---
name: api-file-drawings
description: POST /files/drawings (files:write, MCP tool): a picture with words into Files from an svg or layers, over a site picture, a 3D draft or a colour; its words stay text layers
module: picture_drawing
---

## What does POST /files/drawings do?
- One call draws a picture with words and files it: a document whose words are text layers, so the file opens in the Artifact Canvas with them and they enter the site's translation (`core/picture-text-overview.md`). Before it (#18882) an agent needed a channel's canvas and its save.
- `svg` (its words apart, `workspace/agent-canvas-words-apart.md`) or `layers` (texts and shapes with the fields of draw_picture, at most 12), one of the two; `file` (id or address of a public picture of the site) under it, covering the board, or `drawing` in its place (the id of a 3D draft, `api-3d-drawings.md`; `operations` lays words on its things, `api-file-drawings-on-a-thing.md`); `name`, `description`, `width`, `height` (16 to 4000), `background` (#rrggbb or transparent).
- A size left out is the SVG's, else the file's (fitted into 4000) or the 3D drawing's board, else 1200 x 600; with one side the other follows the shape. An SVG asked for in another size gets it on its root, its view box fitted (`pg_picture_drawing_svg()`).
- The answer: `file`, `texts`, `texts_left`, `pictures_left`, `laid`, `drawing` (`full`, `draft` or empty), `pending`, `layers_kept` and `layers_why`. Handler: `includes/api/resources/file_drawings.php`.

## What is refused?
- An unknown field by its name, a layer's too (`layers[0].colour`). Any fault of a layer with its place.
- `file` that `GET /files` does not list, a private one with the same words as a missing one (confirmed 1, 2026-12-26). A picture of the SVG out of that reach is not drawn and stands in `pictures_left`.
- A picture written inside the SVG as data: the answer says to send it with `POST /files` and to name its address.
- The folder is that of `POST /files` (`api_upload_folder_id`); the application's owner has to be allowed to edit it (403).
- A rehearsal runs every check and writes no file, row or job.

- `file` with `drawing`; an SVG over a drawing that paints its whole ground, which would hide it.

## Who writes the file?
- `pg_picture_drawing_write()` (`includes/fn/picture_drawing.php`), for this route and the Studio's draw_picture (`designer/assistant-draw-picture.md`). A talk's draw_picture still writes its own, into the talk's private folder (`workspace/assistant-picture-card.md`).
- A canvas is a PNG with one version (source `agent`).
- Words and shapes over `file` alone keep its format (JPEG, PNG, WebP, AVIF where the server writes them; not an animation): the photo, cut and sized to the board, is version 1 and the file with its layers version 2, as when a person draws on a photo. A `background` sent with a see-through format makes it a canvas.

## What when the server cannot draw it?
- `pending` is true: the file holds a blank, or the photo without its words, and the document carries `picture: pending` and `by: {"kind": "files"}`. That `by` tells it from a channel's, a talk's or the Studio's pending picture, which only their own screens draw: a talk's is one person's.
- An open panel page of a person who may edit the folder draws it: `core/picture-drawing-waiting.md`.

## Tests?
- `tests/picture_drawing_test.php`. Requests, the panel's drawing and the opened files: on a sandbox.

Related: docs/memory/api/api-file-endpoints.md, docs/memory/designer/assistant-draw-picture.md

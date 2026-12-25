---
name: assistant-draw-picture
description: The Assistant's draw_picture (SA10, #15240): a canvas picture for a picture place, drawn by the server or the browser, saved in the design's folder; its card (Place it, Edit, Draw again)
module: designer_ai_picture
---

## What does draw_picture make?
- In the Studio, a tool of its request (`pg_design_ai_tools()` adds it beside the Console's tools; refused from a channel); a talk has its own (`workspace/assistant-picture-card.md`). `includes/workspace/ai.php` routes it as a page tool, not in `pg_design_ai_tool_names()`.
- Arguments: `page_id`, `node` (an image or `<img>`; a bound src is refused), `file` (id or address of a picture the person may attach, `pg_design_ai_attach_resolve()`), `background` (#rrggbb, white by default), `width`/`height` (16-4000; else the node's own, an `<img>`'s attributes too; else 1200 × 600), `layers` (at most 12, back to front; a line by `x1`, `y1`, `x2`, `y2`), `alt`, `name`.
- The document (`pg_design_ai_picture_doc()`): the file as a layer covering the board (`pg_design_ai_picture_cover()`), then each text or shape layer as an agent's canvas write makes it (`ws_canvas_write_layer()`). A rectangle or ellipse keeps its own w and h. A text with no font or preset is set in Roboto: a font list (`sans`) leaves the drawing to a browser.

## How does a 3D drawing get into it?
- While 3D is offered the request has `read_3d_guide` and `draw_3d` too (`pg_picture_drawing_3d_tools()`), and `drawing` (d1) in place of `file` lays the draft under the layers (`api/api-3d-drawings.md`); 6 drafts and 3 placed an answer. Claude in the Studio has neither yet.

## Who draws it and where is it kept?
- The call is checked with the proposal's earlier operations before anything is drawn (`pg_design_ai_picture_precheck()`, the place's src as a stand-in): a place an earlier call removed is refused with "Nothing was drawn." and no file is written (#16951). Should it fail after the draw, the file is removed (`pg_design_ai_picture_forget()`).
- It is written by `pg_picture_drawing_write()` (`includes/fn/picture_drawing.php`), the writer of `POST /files/drawings` too (`api/api-file-drawings.md`). The server draws it where it draws every part, a missing font file fetched first (`platform/image-server-draw-font-fetch.md`).
- Otherwise the file is a blank PNG and the document is marked `picture: pending`; a document its version refuses is refused before saving, and a pending picture whose version was not kept is deleted.
- A new PNG in the design's folder (`pg_design_ai_attach_folder()`), its document kept with `pg_image_editor_canvas_keep(..., 'agent', true)`: it opens in the Artifact Canvas with its layers, and its texts enter the site's translation (`core/picture-text-translation-draw.md`).
- Every pending picture of a proposal is drawn by the person's browser when its card is drawn (`picturesSync()` in `designer_ai.js`, one per picture) and posted once to `ai_picture_take` (`pg_design_ai_picture_take()`): the person may edit the folder, the newest version is the agent's and pending and still the file's pixels; a conditional UPDATE claims it.

## What does the proposal hold?
- The call adds an `update` of the place's `src` and `alt` to the page's proposal (`pg_design_ai_picture_op()`). The page changes only by Apply.
- `pg_design_ai_proposal_present()` answers `pictures` (`pg_design_ai_pictures_present()`): of the src each place ends with, newest first (`pg_design_ai_picture_placed_srcs()`; a place drawn twice shows its last), every file of this site whose newest version is source `agent` with a canvas document; each with its size, layers, texts, base file, folder and pending document. `picture` is the first of them (#16951).

## How is its card drawn?
- `assistant-draw-picture-card.md`.

## How does Claude draw one?
- `POST /workspace/claude/requests/{id}/picture` with `node` draws into the design's folder; Claude proposes the url.

## Tests?
- `tests/designer_ai_picture_test.php` and `…_hunt_test.php`; the rest: the sandbox.

Related: assistant-draw-picture-card.md, studio-assistant-attachments.md, workspace/agent-canvas-picture.md, assistant-draw-picture-hunt.md

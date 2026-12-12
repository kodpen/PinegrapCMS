---
name: assistant-draw-picture
description: The Assistant's draw_picture (SA10, #15240): a canvas picture for a picture place, drawn by the server or the browser, saved in the design's folder; its card (Place it, Edit, Draw again)
module: designer_ai_picture
---

## What does draw_picture make?
- A tool of a request asked in the Studio only (`pg_design_ai_tools()` adds it beside the Console's tools; refused from a channel). `includes/workspace/ai.php` routes it as a page tool; it is not in `pg_design_ai_tool_names()` (every request's).
- Arguments: `page_id`, `node` (an image content node or `<img>`; a bound src is refused), `file` (id or address of a picture the person may attach, `pg_design_ai_attach_resolve()`), `background` (#rrggbb, white by default), `width`/`height` (16-4000; else the node's own pixel width/height, else 1200 × 600), `layers` (at most 12, back to front), `alt`, `name`.
- The document (`pg_design_ai_picture_doc()`): the file as a layer covering the board (`pg_design_ai_picture_cover()`), then each text or shape layer as an agent's canvas write makes it (`ws_canvas_write_layer()`, `workspace/agent-canvas-layer-writes.md`). A rectangle or ellipse keeps its own w and h. A text with no font or preset is set in Roboto: a font list (`sans`) sends the whole drawing to a browser (`platform/image-server-draw.md`).

## Who draws it and where is it kept?
- The server draws it with `pg_image_draw_document()` where it draws every part; the base file is read from its own copy. Otherwise the file is a blank PNG and the document is marked `picture: pending`.
- A new PNG in the design's folder (`pg_design_ai_attach_folder()`), its document kept with `pg_image_editor_canvas_keep(..., 'agent', true)`: it opens in the Artifact Canvas with its layers, and its texts enter the site's translation as any canvas picture's (the Languages list, `core/picture-text-translation-draw.md`).
- A pending picture is drawn by the person's browser when its card is drawn (`picturesSync()` in `designer_ai.js`, the painter of `workspace_canvas_picture.js`) and posted once to `ai_picture_take` (`pg_design_ai_picture_take()`): the person may edit the folder, the newest version is the agent's and pending and still the file's pixels; a conditional UPDATE claims it.

## What does the proposal hold?
- No new operation: the tool's call adds `{"op":"update","node":ID,"attrs":{"src":url,"alt":…}}` to the page's proposal. The page changes only by Apply.
- `pg_design_ai_proposal_present()` answers `picture` (`pg_design_ai_picture_present()`): the first update whose src is a file whose newest version is source `agent` with a canvas document; size, layers, texts, the base file, the folder, pending, and the document while pending.

## How is its card drawn? (board B4)
- `drawPictureCard()`: head "Picture for {page}", the picture at its own shape (at most 160 px high; "Drawing the picture…" while pending), the lines "1200 × 600 · studio-team.jpg, 2 text layers", "Saved in “{folder}” as a canvas picture", and "and {n} more changes of the page" when it changes more.
- Then the check's line and "Place it" (Apply), "Edit in Artifact Canvas" (`openImageEditor` over the same file: the address stays), "Draw again" (writes "Draw the picture again in another way." into the box; nothing runs before Send).
- The button reads "Place it": the key "Place" is the noun "Yer" in Turkish.
- Start row "Make a picture"; work list line "Drew a picture" with "1200 × 600".

## What is left?
- Claude and the external API have no draw_picture: Claude writes operations through the API, and an endpoint that draws into a design's folder is not built.

## Tests?
- `tests/designer_ai_picture_test.php`: the tool offered in the Studio alone, the sides, the cover, the document's layers and refusals, the card's summary, an address read to a file name. The draw, the take and the card: the sandbox.

Related: studio-assistant-attachments.md, workspace/agent-canvas-picture.md

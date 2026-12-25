---
name: image-server-draw-font-fetch
description: The server fetches the font file of a canvas's words itself before it draws (the five-minute job, an agent's save, a picture into Files or a talk): which faces, from where, how long, after a failure
module: image_font_fetch
---

## Why does the server fetch a font?
- It draws a text only with its face's file in `data/fonts` (`image-server-draw.md`). Before PR #18798 a file came there only when somebody turned a text into outlines, so a site mostly lacked Inter, the default font, and translated pictures and agents' canvases waited for an open panel page.

## Who fetches, and when?
- One function, `pg_image_font_fetch()` (`includes/fn/image_font_fetch.php`): the editor's action `font` (`ui/image-editor-outline.md`) calls it for a person, `pg_image_font_fetch_doc()` for the server.
- The five-minute job, before it draws a waiting row (`pg_picture_tr_server_draw_row()`): the missing faces of that document, open scene and other scenes, in a time of its own beside the drawing's (at most 20 s a run, less where the job's limit is near).
- A request that draws for an agent or an assistant, through `pg_image_font_fetch_now()`: at most 10 s, and only while the request keeps the time a drawing needs. Else the picture waits for a browser. Those are an agent's canvas (`ws_canvas_draw_now()`), and by `pg_picture_drawing_render()` a picture into Files (`POST /files/drawings`, the Studio's draw_picture; words over a photo too) and a talk's draw_picture.
- A dry run stops before the drawing, so it fetches nothing. An assistant whose answer already took most of a minute has no time left for a fetch: its picture waits.
- Nothing else. `pg_image_draw_document()` and `pg_image_draw_font_file()` fetch nothing, so a visitor's request (a share card, a placeholder) never does.

## What may be fetched?
- By the server only a family of the editor's Google catalogue (`ws_canvas_split_google_fonts()`), asked for in the catalogue's spelling, in a weight of whole hundreds. Which weights are drawn stays the renderer's rule (`pg_image_draw_font_file()`). A site font outside the catalogue waits for a browser, or for a person's outline.
- The address is made from that name on `fonts.googleapis.com`; the file is taken from `fonts.gstatic.com` only, no redirect is followed. A document or an agent never gives an address.
- The action's limits: 256 KB of stylesheet in 15 s, 16 MB of font in 30 s, 400 files in the folder; the server's time left cuts these shorter.
- A family without the face asked gives its nearest one under the name asked, as for the action. The renderer sees its weight differs and leaves the text; the file is there, so it is not asked for again.

## What happens when it fails?
- The job and the request go on; the row or the picture waits for a browser as before.
- The face is noted in `data/temp/image_font_fetch.json` and left alone for 1 hour, then 6, then 24. With no answer from the service at all the note is for every face. A fetched face clears its note and the general one.
- A person's action ignores the notes and writes none.

## How was it tried?
- `tests/image_font_fetch_test.php` with a service of its own. On a sandbox (PR #18798): an agent's save fetched three faces of Inter and was drawn in 0.8 s; the job drew a waiting English picture in 1.2 s; with the service out of reach both went on, the next run made no call.
- PR #18986, `data/fonts` empty: `POST /files/drawings` (a canvas, words over a JPEG), the Studio's draw and a talk's draw each fetched Inter and were drawn in under a second; with the service out of reach they waited, the second without a call.

Related: docs/memory/platform/image-server-draw.md, docs/memory/core/picture-text-auto-server.md, docs/memory/workspace/agent-canvas-picture.md

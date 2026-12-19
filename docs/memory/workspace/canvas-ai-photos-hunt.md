---
name: canvas-ai-photos-hunt
description: Bug hunt of the assistants' free photos on a canvas (2026-12-19): a search argument that is not text is refused; a design edit may not name a photo's internal file "photo:n"
module: image_editor
---

## What was read?
- `includes/workspace/canvas_ai_photos.php`, all of it: the search's arguments, `ws_canvas_ai_photo_search()`, the add by source and id, `WS_CANVAS_AI_PHOTOS`, the open canvas's picture step, a design edit's photos, credit and alt text.
- Read only: `canvas_photos.php` (the sources), `assistant_talk_canvas.php`, `canvas_ai.php`, `api_claude.php` (canvas-photos route), `ai.php` (find_photos), `pg_image_editor_assistant.js`.

## What was fixed?
- A `q` or `source` sent as a list (the model's JSON) was searched as the word "Array", with a PHP warning. `ws_canvas_ai_photo_search_args()` now takes only text or a number; anything else is none (q missing, or "source is openverse or unsplash."). Test: `tests/canvas_ai_photos_hunt_test.php`.
- A design edit's add of type picture with `file` "photo:0" was answered by the photo resolver with the edit's found photo: one photo counted, any number of copies placed. `ws_canvas_ai_photo_edit_ops()` refuses an operation whose `file` starts with "photo:" ("Operation n: file "photo:n" is not a file; …"). Same test file.

## What was read clean?
- An id cannot change the request address: Openverse takes only a lower-case UUID, Unsplash only `[A-Za-z0-9_-]{1,64}`; an id of the other source or a crafted one is "not a photo of …".
- The layer's address: Unsplash's `urls.regular` only on `https://images.unsplash.com/`; Openverse's built from the id on `api.openverse.org`. Nothing the assistant sends reaches `src`.
- Licences: only cc0 and pdm Openverse records pass; another or none is dropped from a search and refused by id.
- The limit: one over six is refused whole; the same photo twice counts twice; the open canvas and designs add up through the work file and the run's state.
- q: cut to 200 characters on a UTF-8 boundary, URL-encoded, Turkish letters kept. Credit links are shown only on https (`M.pictureCredit()`); no `innerHTML`. An empty creator reads "an unknown author", an empty title gives no alt and the file name "Openverse".
- A kept file's name: the save's `prepare_file_name()` and `pg_upload_name_blocked()` take a dotted title ("flickr.com", "www.example.com.au") without refusing it.

## What was left, and why?
- A 200 answer that is not JSON reads as an empty page in a search and as "not a photo of …" by id, not as a source that did not answer (`ws_canvas_photo_search_read()`, `ws_canvas_photo_find()` in `canvas_photos.php`, outside the hunt's files). Harmless; no issue.
- The design edit counts its photos after the save, not in one step with the check: two calls of Claude's canvas route at once can pass six. `canvas_ai.php` is held by an open PR; rare, no issue.
- A title with a slash names the kept file after its last part ("AC/DC" → "DC"): cosmetic, in the panel's save.

Related: assistant-canvas-photos.md, agent-canvas-stock-photos.md

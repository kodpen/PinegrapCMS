---
name: assistant-canvas-photos
description: Free photos for both assistants' canvases: Pinegrap AI's find_photos, Claude's canvas-photos route, an add of type photo by source and id on the open canvas and on a talk's design, six an answer
module: image_editor
---

## Who asked, and where is it?
- Owner: "asistanlar bu görselere erişebilsin". Both assistants search and add the free photos (`includes/workspace/canvas_ai_photos.php`).
- Built after #16419 and #16537 (agent channel message 3661). `canvas_photos.php` is only called (`agent-canvas-stock-photos.md`).

## How is a photo found?
- Search: Pinegrap AI's tool `find_photos` (source, q, page), offered with the canvas tools and with `change_canvas`; Claude's `GET /workspace/claude/requests/{id}/canvas-photos` (`workspace:read`, `mcp` false, asker's own session), a talk's request only. Both read `ws_canvas_photo_search()`, answering as `GET /workspace/canvas/photos`. A `q` or `source` that is not text counts as none. Named in Claude's routine text, its canvas brief and the two canvas routes' descriptions.
- A phrase no free photo is found for is searched by fewer words, and the answer's `q` is the words that found the photos: `designer/site-photos-search.md`.
- In the Studio `find_photos` searches the free photos for a page: `designer/assistant-page-photo.md`.

## How is one added?
- Add: an add operation of type `photo` with `source` and `id` (x, y, w, h, name). The server reads it again with `ws_canvas_photo_find()` before the operation is kept; an unknown id, Unsplash without its key or a busy source refuses the whole call ("Operation n: … Nothing was changed.").

## How does the open canvas place it?
- The open canvas (`change_canvas`, Claude's canvas-steps): the op becomes an image step with `natural`, `credit`, `alt`, `photo` {source, id} (`ws_canvas_ai_photo_step()`) and the looks it was given (`ws_talk_canvas_photo_step()`).
- Unsplash keeps `src` (its `urls.regular`) and is counted as a download once. A free photo carries `photo.full`/`thumb`, on Openverse's host only (`platform/photo-route-copied-photos.md`); the canvas reads its pixels as the Photos panel's pick does (a data: picture, kept as the site's file on Save) before the job runs.
- `pg_image_editor_assistant.js` carries credit, alt and fileName onto the added layer; a photo it cannot load is a row "Not done: the photo could not be loaded."

## How does a talk's design place it?
- A talk's design (`edit_canvas`, Claude's canvas route action edit): the op becomes an add of type picture with file "photo:n" (another operation naming a "photo:" file is refused), checked on the photo's own size first, then the Openverse photo is kept as a file in the canvas file's folder (the Site Log names the writer) and Unsplash counted, as `POST messages/{id}/canvas/photo` places one.

## How many an answer?
- At most six photos an answer (`WS_CANVAS_AI_PHOTOS`), the open canvas and designs together, counted in the request's work file (`photos`) and the run's state; past it: "An answer adds at most 6 photos and this one has added n: add at most m more. Nothing was changed."

## Tests?
- `tests/assistant_canvas_photos_test.php` and `tests/canvas_ai_photos_hunt_test.php` (no network: every refusal there comes before a source is asked). Hunt: `canvas-ai-photos-hunt.md`.

Related: agent-canvas-stock-photos.md, assistant-talk-canvas.md, assistant-claude-canvas-routes.md, claude-talk-canvas.md, ui/image-editor-assistant-steps.md

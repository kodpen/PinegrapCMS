---
name: agent-canvas-stock-photos
description: An agent's stock photo on a canvas (GO9 part 2, #14599): GET workspace/canvas/photos (Openverse, Unsplash where connected), POST messages/{id}/canvas/photo, the credit line, the download and the hosts
---

## Which routes are there?
- `GET /workspace/canvas/photos` (`workspace:read`, tool `workspace_canvas_photos`): `source` openverse or unsplash, `q`, `page` 1 to 50; answers `source`, `page`, `more`, `photos` [{id, preview, width, height, author, license cc0|pdm|unsplash, credit}]. Openverse needs `q` (422 on `q`); Unsplash without words lists its popular photos.
- A page the source refuses (Openverse's 400 past its last page or its keyless 240 results) is an empty page, `more` false, not 503; `more` is never true on page 50, the route's last (`ws_canvas_photo_search_read()`, #14658).
- `POST /workspace/messages/{id}/canvas/photo` (`workspace:write`, `dry_run`, tool `workspace_messages_canvas_photo`): `version`, `source`, `photo` (the id), optional whole-pixel `x`, `y`, `w`, `h` and `name`. Answers the canvas as an edit does plus `photo` {layer, source, id, credit}.
- Both are MCP tools: a photo on the agent's canvas is an edit like the edit route, no own-words write nor a decision of the person (`api/api-mcp-no-tool-routes.md`).

## Where is a source offered?
- Openverse always (keyless, as the panel's Free photos: CC0 and public domain only). Unsplash only where `pg_unsplash_key()` is set (Connections › Unsplash, `platform/unsplash-access-key.md`); else 422 on `source`.
- The server asks only `api.openverse.org`, `api.unsplash.com` and `images.unsplash.com` over https (`ws_canvas_photo_host_allowed()`), 15 s timeout, an answer cap. The Unsplash key goes in the `Authorization: Client-ID` header, never in an address, an answer, an error text or a log line.
- A busy source (429) or one that does not answer: 503 `service_unavailable`; a refused key says only that the source did not answer.

## What does a placed photo become?
- The photo is read again from its source by id (`ws_canvas_photo_find()`), so its licence and credit are the source's own; an unknown id, or an Openverse one under another licence: 422 on `photo`. The box and name are checked on its own size before anything is downloaded; `api_dry_run_stop()` is above the download.
- Openverse, as the panel: the full size from Openverse's thumbnail proxy (the plain thumbnail when that fails), within `ws_upload_max_bytes()`, checked as PNG, JPEG, GIF or WebP by its bytes (the last two drawn again as PNG; its size as shown, Exif applied), held to the upload cap and kept as a file in the canvas file's folder by `pg_image_editor_keep_picture()`, as the design file's pictures.
- Its file's name is the title without dots (`ws_canvas_photo_file_stem()`): the upload rules refused "flickr.com.png", so no photo was placed. The layer has `src` and `fileId` of that file.
- Unsplash, as the panel (architect 2026-11-26, `ui/image-editor-unsplash.md`): the layer keeps the returned `urls.regular` address, no file; its `download_location` (only on `api.unsplash.com`) is called once, as the dialog does on a pick.
- The layer is the add operation's picture (at most 40 % of the board, centred, or the box given), with `credit` as `M.openverseLayer()` / `M.unsplashLayer()` keep it, `alt` the title or alt text, and for Openverse `fileName`.

## How is the credit read?
- `ws_canvas_photo_credit_line()`: "Photo by {name} on Unsplash" (only with both links on unsplash.com, as `M.pictureCredit()`), or "Photo by {creator} via Openverse · CC0 (no rights reserved)" / "· Public domain" ("an unknown author" without a creator), the panel's own `lang()` words.
- The canvas read gives it as `credit` on an image layer (`ws_canvas_layer_read()`), so `GET /workspace/messages/{id}/canvas` and Pinegrap AI's `read_canvas` show it.

Assistants: `assistant-canvas-photos.md`.

Code: `includes/workspace/canvas_photos.php`, handlers in `api_canvas.php`. Tests: `tests/workspace_canvas_photos_test.php`, `tests/assistant_canvas_photos_test.php` (no network).

---
name: image-editor-drop-address
description: A site item dropped or pasted on the Artifact Canvas by its address (CD2 #16247): M.dropAddress(), the action site_file and its gates, the layer by its kind, no outside fetch, what was never tried
module: image_editor, image_editor_drop
---

## What address does the canvas take?
- A drag with no file but `text/uri-list` (a picture, video or sound dragged from another tab), and a paste with no file and no layers copied with Ctrl+C. A file still wins (`image-editor-drop.md`); copied layers still come back first on a paste.
- `M.dropAddress({ uri, html, text }, location.origin)`: the first line of `text/uri-list` (`#` lines skipped), else the first `img`, `video`, `audio` or `source` `src` of `text/html`, else a `text/plain` that is one http(s) address. A data:, blob: or user-name address, a file path as text, text with an address inside: none.
- Same site: scheme, host and port equal, case and default port ignored. The path is sent without its query and fragment.
- A drag started inside the window (`dragstart` on the dialog) and a text field under the drag are not taken.

## What does the action site_file do?
- `includes/fn/image_editor_drop.php`: `{ path }` -> `{ file: { id, name, url, kind, size, width, height, svg } }`. `pg_image_editor_site_file_name()` takes one segment after `PATH`, decoded; a whole address, `//host`, a deeper path, a dot name or a control character is no name. The kind is the extension (`pg_image_editor_site_file_kind()`).
- The gates of Import's lists: `pg_image_editor_sticker_where()` (pictures and SVG, with `pg_picture_tr_hidden_sql()`) or `pg_image_editor_sound_where()` (videos, sounds), the closed folders, a role-3 user's folders, then `pg_image_editor_workspace_closed()` and `pg_chat_attachment_files_refused()`.
- Every refusal is "Sorry, we could not find the file.": a missing file and one the person may not read read the same. Nothing is fetched by the server.

## What becomes of the item?
- With the editor's API (`dropSiteFile()`): a picture through `importPicked()` / `addFilePicture()` under the pointer (`dropSpot`, a photo frame under it filled), an SVG through `svg_import` by its id, a video through `clipPicked()`, a sound through `addSound()`. Nothing is uploaded again.
- With a callback save (Workspace): a picture or an SVG is fetched with the person's own session (`credentials: 'same-origin'`) and goes through `dropFiles()` / `importFile()`; a video or a sound gets `clipNeedsFiles` / `soundNeedsFiles`; a missing one "Sorry, we could not find the file.".
- Another site's address: "This item is on another site: copy it and paste it here, or save it and drop the file." Nothing is fetched.

## Where are the tests?
- `tests/image_editor_drop_address_test.php`: the addresses (three kinds, same site or another, a query), the name and kind, the action's refusals and gates, the editor's paths.

## What was never tried in a real browser?
- CD1 and CD2 were tried on a sandbox with synthetic `DragEvent`s and `ClipboardEvent`s only. Not tried: a real drag from the desktop or from another browser tab (what each browser puts in a cross-tab drag), an MP4 address (headless Chromium has no H.264; WebM was tried), `site_file` for a role-3 user and for a Workspace conversation's file (read in code only).

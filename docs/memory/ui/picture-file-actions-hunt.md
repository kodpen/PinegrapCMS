---
name: picture-file-actions-hunt
description: Bug hunt of a picture's file actions (Rotate, Optimize, Scale down, the facts read again) behind api.php picture_file: what was fixed, what read clean, what was left
module: picture_file_actions
---

## What did the hunt read?
- `includes/fn/picture_file_actions.php` and `pg_panel_picture_file()` in `includes/panel/explorer.php`, with `optimize_image()`, `pg_process_image_file()`'s rotate, resize and animated paths, and the card's `runFileAction()` (`product_builder.js`).

## What did it fix?
- Scale down of a picture already within the product ceiling (a tile drawn before the file was scaled elsewhere) re-encoded it at the resize quality and said "scaled down". Now `pg_picture_file_scale_needed()` leaves it alone and the answer is "already as small as we can make it".
- Two requests on one file at once (a second click, another tab) both wrote it, and the size columns could come from the other picture. Every action but `facts` now runs under `GET_LOCK` (`pg_picture_file_lock_name()`, per file and database); a held file answers reason `busy`: "Sorry, … is being changed already. Please wait a moment and try again."
- Two turns in one second answered the same `version` (files.timestamp counts seconds), so the card asked for the same `?v=` address and kept showing the first turn. A change whose timestamp did not move is written one second on (`pg_picture_file_next_version()`).
- A turn refused on an animated GIF, PNG or WebP said "Optimizing it would leave only the first frame"; both turns now say "Turning it …" through `pg_image_rotate_failure_message()`: the picture menu's, and the File Manager's file window Rotate (`pg_explorer_handle_rotate()`, #17023), which also takes its type and missing-file sentences from it.
- A `do` sent as an array gave an "Array to string" warning; it is read as a string only.
- Tests: `tests/picture_file_actions_test.php`; the File Manager's Rotate in `tests/explorer_handle_zip_test.php`.

## What read clean?
- The gate: session, `validate_token()` (CSRF) before any read, then the File Manager's own rule (`check_edit_access()` on the folder, Designer for a design file), ERP documents, the Recycle Bin (subfolders included), addresses. The file is found by its exact stored name and every action works on the row's id and name, never a path from the request.
- Thumbnails and derivatives: signed by the file's mtime and size, so a turn or Optimize makes them stale by itself. Translated picture rows: the daily prune handles a file changed outside the editor (`core/picture-text-translation-store.md`).
- A missing file answers `missing` with no warning; SVG is refused by type; palette PNG and JPEG quality are the engine's (`platform/image-gd-palette-png.md`, `platform/image-editor-jpeg-start-quality.md`).

## What was left?
- Bug issue: the card's quiet `facts` read (after the Artifact Canvas) clears `aria-busy` of a running action on the same tile (`product_builder.js`).
- Optimize and Prepare WebP in the File Manager keep their own sentences (`pg_optimize_failure_message()`, the WebP copy lines); only Rotate shares the turn's.

Related: docs/memory/ui/picture-tiles-file-actions.md

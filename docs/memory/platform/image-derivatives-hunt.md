---
name: image-derivatives-hunt
description: Bug hunt of image derivatives and the image engine (2026-12-17): the upload's WebP conversion, the engine's failed write, Prepare WebP on ERP documents; what read clean, what was left
module: image
---

## Which area and files?
- `includes/image_engine.php` (engine, derivatives, slots, ICC, orientation), the sweep and warm-up in `includes/fn/image.php`, the derivative path of `get_file.php`, `includes/image_negotiation.php`, `optimize_image.php`, the File Manager's upload, rotate and Prepare WebP (`includes/explorer/`). Hunted in `[iş] Bug hunt — image derivatives and processing`, after `image-vary-check-hunt.md`.

## What was fixed?
- Upload with "WebP" ticked (`pg_explorer_handle_upload()`): the engine wrote WebP bytes over the uploaded `photo.jpg` and renamed it after; a failed rename stored a `.jpg` row holding WebP bytes. Now the engine hands the bytes back (`write => false`) and `pg_image_store_converted()` (`includes/fn/image.php`) writes them under the `.webp` name, deleting the upload only once that name holds them; a failed write keeps the upload as it came, reason `write_failed`.
- `pg_process_image_file()`: a write over the file that failed part way (full disk) left `<name>.pgopt<pid>` in the file directory for good; it is removed now.
- Prepare WebP made the WebP copy of an ERP document in `data/cache/img`, which `get_file.php` never serves (personal data gets no derivatives). `pg_explorer_webp_copy_allowed()` refuses ERP documents and attachments.
- Tests: `tests/explorer_handle_upload_test.php`, `tests/image_pipeline_test.php`.

## What read clean?
- Derivative width rounding, long edge, format fallback, signature and name, the `.try`/`.skip`/`.lock` order, encode slots, prune, the reasons not remembered (`no_library`, `no_webp`, `no_avif`, `color_profile`).
- Sweep (stale entries per signature and switched-off format, cursor, set-aside folders; a failed `files` read is fatal, so it never wipes the cache), both warm-up passes, the format probe and `formats.json`.
- GD and Imagick halves: alpha kept for PNG/GIF to WebP with and without a resize, EXIF orientation 2-8 in both halves, CMYK, ICC embed into JPEG/PNG/WebP (RIFF padding), memory ceiling, `pg_image_destroy()`.
- `pg_image_panel_thumb_url()` and its twin `thumbUrl()`, srcset building, the Accept parse, mail `f=original`, Range and X-Sendfile for derivatives.

## What was left?
- A TIFF on a GD-only server gets a permanent `.skip` (`unsupported`), kept after Imagick is installed until the file changes.
- Prepare WebP on a Workspace file makes a full-size copy that is never served (a Workspace file gets only its 320 px copy); telling a Workspace folder apart needs the channel queries of `get_file.php`.
- `formats.json.tmp<pid>` and the warm-up's temporary files at the cache's top level are not swept when their request dies (a few bytes).

Related: docs/memory/platform/image-derivatives.md, docs/memory/platform/image-processing-engine.md

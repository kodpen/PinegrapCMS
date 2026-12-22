---
name: image-optimize-hunt
description: Bug hunt of Optimize and Resize: ERP documents and binned files refused in optimize_image() itself, Resize leaves a small optimized picture alone; what read clean, what was left
module: image
---

## Which files never go through Optimize or Resize?
- A document the ERP module keeps and a file in the Recycle Bin, folders inside it included: `pg_optimize_refusal()` (`includes/fn/image.php`), asked by `optimize_image()` itself before the file is read. The File Manager and Edit Files refused ERP documents already; `optimize.php`, reached from the dashboard and the design file list with an id alone, wrote over both.
- The answers: "ERP documents are read-only in the file manager." and "… is in the Recycle Bin. Restore it first."

## Why did the dashboard offer files of the Recycle Bin?
- A folder keeps `folder_archived = '0'` when it is deleted, and `pg_dashboard_files_where()` (widget 18, the File management card, the new files count) left out archived folders only. It now adds `pg_designer_not_binned_sql('files.folder')`.

## When does Resize do nothing?
- When the picture is optimized and its longer edge is within the trigger: `pg_optimize_resize_done()`, on the pixels the file on the disk has. The answer is "… is already as small as we can make it." Before, each press encoded it again and lost a little of the picture (a WebP 14.9, 14.5, 14.0 KB). A picture not optimized yet is still compressed once.

## What read clean?
- JPEG, PNG, WebP, flat GIF and BMP on GD: transparency, the saved size and pixels, no write when nothing is gained; a turned phone photo (pixels and row both turned), a moving GIF, SVG, a broken file, a missing one: each its own sentence, file untouched.
- `optimize.php`: token, folder right, Designer for a design file, a fixed list of return screens.

## What was left?
- Optimize takes no lock outside the picture menu (`GET_LOCK` there): two screens at once can encode one file twice. It writes a Site Log line but no audit record, which Rotate does.
- Not run live: Imagick, a full disk, a picture in the object store (read only).

Related: tests/optimize_image_types_test.php, docs/memory/platform/image-optimize-messages.md, docs/memory/ui/picture-file-actions-hunt.md

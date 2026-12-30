---
name: assist-picture-file-gone
description: A picture of a flow's assistant job whose file is gone from the disk or the storage: why the job stopped with a ValueError on PHP 8, what it answers now, how a picture's size is read safely
---

## What happened when a made picture's file was gone?
- `pg_file_local_copy()` answers '' for a file that is not on the disk and cannot be fetched from the storage. `getimagesize('')` throws a `ValueError` from PHP 8.0 on, which `@` does not hold back: the job stopped there and the error log got a fatal line.
- Two places read the size that way: `row` of `ws_assist_making_files()` (a picture the job takes into a drawing or an edit) and the end of `ws_assist_picture_put()` (a picture put on a page).

## What is answered now?
- The file is looked for first (`is_file()`). `row` answers null, so the model reads that the file is not a picture this job can use; a picture put on a page is answered with width and height 0.

## How is a picture's size read from a file's id?
- `$path = pg_file_local_copy($id);` then `is_file($path) ? @getimagesize($path) : false`. The same holds for `file_get_contents('')` and every other reader of a path: on PHP 8 an empty path is an exception, not a warning.

Tests: `tests/job_post_with_cover_test.php`, `tests/workspace_assist_picture_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/workspace-flows-assist-picture.md

---
name: bug-hunt-areas-video-frame-lists
description: Bug hunt of a video's frame and length in Files, the picker and the canvas video list (#14733), 2026-12-10: one fault fixed, what read clean, what was left
---

## What was looked at?
- All of #14733's code: `pg_video_list_details()`, `pg_video_facts_kept()`, `pg_video_list_frames()`, `pg_video_length_label()` / `_spoken()` (`includes/fn/video_frame.php`).
- `pg_image_panel_thumb_url($url, true)` and its twin `thumbUrl()`, the File Manager's `videoThumbHtml()`, `thumbBroken()`, Size column and details rows (`view_folders.php`, `pg_explorer_file_payload()`).
- The picker's `pg_picker_file_details()`, `videoMarks()`, `pickImage()`, the list view's Size column, and the canvas's `video_files` action with `clipFileThumb()` / `clipFileLength()`.

## What was fixed?
- A picker field (`pg_picker_field()`, its search rows and a pick written by `Field.set()`) drew its picture with no fallback. A video's frame the host cannot read, or a file in the Recycle Bin (its address is built from the original name, not the parked one, so it 404s), left the browser's broken-image glyph in the field's box.
- `pg_picker_field_markup()` now prints the box's icon on the picture (`data-pg-picker-icon`) and `pg_picker.js` swaps the icon in on the image's error (a capture listener; a picture that finished before the script ran is asked for once more, since an SVG without a size also reads `naturalWidth` 0). Test: `tests/picker_test.php`.

## What read clean?
- The length label and spoken length (rounding, hours, under a second), the frame address with and without a query or fragment, the File Manager tile fallback (access badge kept), the attachment rule in Files (the picker's own query leaves attachments out), the picker dialog's tile and pick-box fallbacks, the list view's Size column, `pg_ffmpeg_can()` being probed once per request (static), the canvas list's null child and its lazy frames.

## What was left, and why?
- The canvas's `video_files` list does not leave out form and comment uploads (`attachment = 1`), so it asks for a frame `get_file.php` refuses; the row falls back to the film icon. Harmless, older than #14733's frame, left.
- `.m4v` has no play icon in `pg_picker_file_icon()` / `fileIcon()` (generic file icon); cosmetic.
- `get_file.php`'s answer to a frame it cannot make belongs to the `video-frame-facts` hunt (#14731's files).

Related: docs/memory/platform/video-frame-lists.md, docs/memory/workflow/bug-hunt.md

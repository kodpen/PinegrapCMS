---
name: bug-hunt-areas-designer-poster-switch
description: The bug hunt of the designer Video panel's "Use a frame of the video" switch and the poster the page pass swaps per language (#14735), 2026-12-10: one fault fixed, what read clean
---

## What did the hunt read?
- The files #14735 changed: the Video panel's frame helpers and switch in `assets/js/style_designer.src.js`, `includes/designer_screen.php` (`videoFrames`), the page pass's poster place in `includes/fn/picture_translation.php`, their tests; and the frame's answer in `get_file.php` and `includes/fn/video_frame.php`, `pg_ffmpeg_can()` in `includes/fn/ffmpeg.php`.

## What was fixed?
- Binding a video's file to a record field (Data panel or the code view's token) while "Use a frame of the video" was on kept the old file's frame as the poster: every record's video showed that one film's frame as its cover. `_sdNodeSetBinding()` now removes a poster that is the frame of the file being bound (`_sdVideoBindingDropsFrame()`); a picture of its own stays. Test: `tests/designer_video_item_test.php`.

## What read clean?
- When the switch shows (site MP4 or WebM right below the site path, the host reads frames, nothing bound), what it writes (`<file>?w=1440&f=webp`), Off clearing the poster, a new file picked while on (the picker fires `input` then `change`; only `change` writes, so the frame follows), percent-encoded names from the picker.
- The canvas draws the unbound poster as written; the Focus control reads it like any poster.
- The page pass: the poster's `any` kind, the query kept, `&amp;v=<drawn_at>` after it, `get_file.php` ignoring `v` (`pg_video_frame_request()` reads only `f` and `w`); the page's one query and a page save's waiting rows.
- `pg_ffmpeg_can()` on the designer screen: `pg_image_editor_put()` it writes the probe with is loaded by `functions.php`.

## What was left, and why?
- Changing `src` in the Attributes panel by hand does not move a frame poster: that panel writes raw attributes, the poster shows there too, and the Video panel then shows the switch off with the old frame in Poster image.
- A video replaced in Files under the same name keeps its old frame in browsers for the week `get_file.php` lets them keep a derivative: the same for every `?w=` picture, not this switch's.

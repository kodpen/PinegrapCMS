---
name: video-frame-lists
description: A video's frame, play mark and length in the File Manager, the picker (Workspace paperclip too) and the Artifact Canvas's video list (#14733); where the length comes from, the fallback icon
module: video_frame
---

## What does a list draw for a video?
- An MP4, M4V or WebM in Files: its frame (`?w=320&f=webp`, `video-frame-facts.md`) cut to the box (`object-fit: cover`), a play mark (`bi-play-fill` in a round dark scrim) in the middle and the length as a small dark pill in the lower right corner, left of the access badge (File Manager) or of the lock where the picker draws one (`has-lock`, #15049). Since #14733; the whole feature: `video-frame.md`.
- The marks show only once the frame has loaded (`is-loaded` / `is-ready`). A frame that fails (no ffmpeg on that request, a `.skip`, 404) gives the file icon back with no mark; the access badge is kept.
- The `img` has an empty `alt` (the name stands beside it); the length is said as "Length: 1 minute 3 seconds" (`pg_video_length_spoken()`) from a `visually-hidden` span, the "0:42" shown is `aria-hidden`.

## Where is it drawn?
- File Manager (`view_folders.php`): tiles by `videoThumbHtml()`, the frame as wide as the tile (`--pg-tile` less 20 px) and cut to it: a portrait frame at its own width put the pill half off it (#15049); list rows the small frame alone (no mark) and the Size column "12 MB · 0:42"; the details panel adds "Duration" and "Size in pixels" once the facts are read ("Duration", not "Length": that key is "Uzunluk", a distance). Quick Look and the preview pane keep their player.
- Picker (`pg_picker_file_details()`, `pg_picker.js` `videoMarks()`): in every kind, so the Workspace paperclip's "From the file manager" (kind `channel_file`) and the canvas's Video from the site (`canvas_video`) draw it too. The list view hides the marks and adds the length to the Size column (7.5rem wide, 7rem on the phone sheet, so "805 KB · 1:03:20" fits). A chosen file's picture falls back to its icon too (`pickImage()`).
- Artifact Canvas's own Video list (action `video_files`, where the picker is not loaded: a site page in Edit mode): the frame in the row's box (48 x 27) in the film icon's place, the length after the name. Its box has `min-width: 0`: a long name widened it past a 360 px screen before (#14733).

## When does a list ask for a frame?
- Only where `pg_video_list_frames()` says so: `pg_ffmpeg_can()['clips']` (the probe kept in `data/temp/ffmpeg.json`). Without ffmpeg every list draws the file icon as before and asks for nothing.
- Never for a form or comment upload (`attachment = 1`): `get_file.php` answers none for it.
- `pg_image_panel_thumb_url($url, true)` and its twin `thumbUrl(url, true)` add `w=320&f=webp` to `.mp4`, `.m4v`, `.webm`; without the flag a video's address stays as it is. `window.pgPanelThumbUrl()` in `backend.src.js` takes no flag.

## Where does the length come from?
- `pg_video_list_details()` reads only the facts already kept (`pg_video_facts_kept()`); a list never starts ffmpeg. A File Manager upload reads them (`video-frame-upload-warning.md`), so its first listing has the length; a video that came another way gets it from its first frame request, at the next listing.
- `pg_video_length_label()`: "0:42", "12:05", "1:03:20" from an hour on; under a second reads "0:01".

## Tests?
- `tests/video_frame_test.php`: the label, the spoken length, the thumb address with frames, the list details without a video or for an upload, the kept facts read without ffmpeg (and after a real frame where ffmpeg is here).

Related: video-frame-facts.md, image-panel-thumbnails.md, ffmpeg-host.md, ui/picker-site-lists.md

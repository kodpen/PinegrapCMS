---
name: video-frame-screens
description: Screens of the video-frame plan in words: a video's frame, play mark and length in the File Manager, the pickers and a Workspace file card; the poster choice; the upload warning
---

## What holds on every screen?
- Parts come from the Design examples screen (`design_examples.php`) and keep `ui/screen-composition-rules.md`; no step waits for a drawing (`workflow/screen-described-in-plan.md`).
- A video's picture is its frame cut to the box as a picture's is (`object-fit: cover`), with two marks over it: a play mark (`bi-play-fill` in a round dark scrim) in the middle, and the length in the lower right corner as a small dark pill, "0:42", "1:03:20" from an hour on.
- Without ffmpeg, before the frame is made, or when it fails: the file icon as today, no mark, no length. Nothing jumps when the frame arrives: the box keeps its size.
- The picture's `alt` is empty where the name stands beside it; the length is read as "Length: 42 seconds" by a screen reader (`ui/panel-image-alt.md`).
- 360 px, dark and light, and a right-to-left language are opened by each screen step.

## File Manager (VF2)
- Tile view: the frame fills the tile's picture box, the marks over it; the name under it as today.
- List view: the small frame in the row's picture cell, no play mark at that size; the length in the Size column's line as "12 MB · 0:42".
- Details panel and Quick Look keep the player they have; the panel's facts add "Length" and "Size in pixels" where the facts are read.

## The pickers (VF2)
- The picture and file picker's tiles (`pg_picker_file_details()`) and the Workspace paperclip's "From the file manager" draw a video as the File Manager's tile does.
- The Artifact Canvas's Import and Video lists (`video_files`): the frame in the row's box in place of the film icon, the length after the name.

## A video in a Workspace message (VF3)
- The message file card of an MP4 or WebM: the frame as the card's picture at a picture card's size, the marks over it, the name and size line under it as today. A click opens what it opens today.
- Files sent together as a group: the video's cell in the group draws the frame with the marks.
- The channel's Files tab: the small frame in the row, the length after the size.

## The poster choice (VF4)
- The designer's video options, under the poster's picker: a switch "Use a frame of the video", help text "The cover follows the video, in every language." On, the poster's picker is hidden and the stage shows the frame.
- Shown only while the element's file is a site MP4 or WebM and the server reads frames; else the options stay as today.

## The upload warning (VF5)
- In the upload's result, on the file's own line, a warning line (amber, `bi-exclamation-triangle`): "Most browsers cannot play this video ({codec}). Save it as an H.264 MP4 or a WebM." The file is kept and listed; nothing else changes.
- A sound-only fault reads: "Most browsers cannot play this video's sound ({codec})."

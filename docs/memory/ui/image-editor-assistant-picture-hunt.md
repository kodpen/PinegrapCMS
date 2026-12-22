---
name: image-editor-assistant-picture-hunt
description: The bug hunt of the Artifact Canvas Assistant's picture (2026-12-21): what was fixed, what read clean, what was left
module: image_editor
---

## What was fixed?
- A stale picture: edits made while the Layers tab showed left the picture drawn before them, and the next line from the Assistant tab carried it, so the assistant saw the canvas as it was. Now `assistPictureSoon()` drops the picture on a `renderView()` behind Layers and stops a drawing under way; showing the tab draws a new one.
- A lost outline: `ws_talk_canvas_check()` counted an outline given as an array (read back from the request's `ai_state` by `ws_talk_canvas_of()`) with every letter escaped (`\u015f`), the send counted it in UTF-8. An outline with much Turkish text passed the send and was refused on the way back: no canvas block, no picture words. Now both count UTF-8 with slashes as they are.
- The photo's base cache ignored the version drawn on (`versionBase`): a version opened or restored with the same crop and colour kept the previous photo in the picture. The key now names the file and the version.
- The drawing gave `animBase` back after `renderFrame()` even when the export dialog had opened meanwhile and set its own: it is given back only while it is still the one lent and no dialog is open.

## What read clean?
- `ws_talk_canvas_picture_check()`: prefix, strict base64, JPEG magic and `getimagesizefromstring()`, 1024 px, 400 KB, the scale's type and range; the room the picture adds to the outline's own limit.
- The file's path (message id only, `data/` denied to the web), the two-day clean-up, the sender and read checks of `ws_talk_canvas_picture_file()`, Claude's route and Pinegrap AI's first turn agreeing on when a picture is told.
- `M.assistPictureSize()` / `assistPictureFit()` and the same limits on both sides.

## What was left?
- A picture that cannot be drawn (a foreign image, a base the server refuses) is tried again on every panel drawing while the Assistant tab shows, each time fetching the base again; no harm seen, only requests.
- A line sent within about 300 ms of an edit still carries the picture drawn before it (drawn ahead by design); after a scene opened it goes without one (#17729).

Related: image-editor-assistant-picture.md, workspace/assistant-canvas-picture.md, workspace/assistant-talk-canvas.md

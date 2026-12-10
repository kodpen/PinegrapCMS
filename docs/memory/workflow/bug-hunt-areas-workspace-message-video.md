---
name: bug-hunt-areas-workspace-message-video
description: Bug hunt of a video in a Workspace message (#14734's frame, play mark and length; 2026-12-10): no fault in the free files, one in workspace.js opened as #14777, what was read clean
---

## What was the area?
- A video in a Workspace message as #14734 built it: the message file card, a group's tile, the Files tab's Videos, and the 320 px frame `get_file.php` answers after the channel file gate (`workspace/workspace-file-video-frame.md`).
- Read: `get_file.php` (the frame branch, the object store answer, cache headers), `includes/workspace/files.php` (`ws_file_frame_url()`, `ws_file_frames_read()`, `ws_file_video_length()`), `messages.php` (the `frame` and `length` payload), `screen.php` (the strings), and, read only, `workspace.js` and `backend.src.css` (held by SS3) and `includes/fn/video_frame.php` (held by two open hunts).

## What did it find?
- Issue #14777: a video under half a second shows "0:00" and is read as "Length: 0 seconds", while the File Manager shows "0:01". `videoClock()` and `videoLengthSpoken()` in `workspace.js` round to 0 below 500 ms; the PHP twins take at least 1 s. Fixed by its own PR after the hunt (`workspace.js` was held by SS3 then).
- Nothing in the files the hunt could edit; its PR holds this file alone.

## What was read clean?
- The frame address: an MP4, M4V or WebM only, an address with `w` or `f` left alone, none without the kept probe; the gate forces 320 px for a Workspace file and sends it `private`; Last-Modified follows the frame file.
- The length: read from the local file's kept facts by the same files id and path `get_file.php` makes them from; 0 for the object store, as memory says; `functions.php` loads the image engine, so a message list finds the cache folder.
- An object-store video without a local copy: 404 `no-store`, the card keeps its player.
- The card, the group tile and the Files tab: a failed frame removes its marks and draws the player or the browser's still; under "+N" the frame alone.

## What was left, and why?
- A frame answered 503 (another request holds the lock, or both encode slots are busy, as when a channel with several new videos opens) counts as failed for that drawing: the card shows the player, a tile the browser's still, until the next load. The File Manager lists do the same (`platform/video-frame-lists.md`), and it is no worse than before #14734, so it is no fault of this area.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-file-video-frame.md, docs/memory/platform/video-frame.md

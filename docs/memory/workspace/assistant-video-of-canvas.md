---
name: assistant-video-of-canvas
description: make_video, the assistant's tool that turns a canvas into a video - its arguments, whose rights it asks, how the model learns the canvas's file id in a later request
---

## What is make_video?
- Pinegrap AI's tool in a talk, a channel and on a task (beside draw_picture): `file` (a canvas the asker may view, `pg_folder_view_access()`), `format` mp4 or webm, `name`. `ws_talk_video_tool()` and `ws_talk_video_make()`, `includes/workspace/assistant_talk_pieces.php`.
- The canvas as it is then is kept in `data/assistant_talk/piece-<id>.json`, so a later edit does not change the video. Work row "Started a video". How it is drawn: `assistant-background-pieces.md`.
- Claude has no route for it yet.

## Where does the model get the canvas's file id?
- From `file` in the answer of draw_canvas and edit_canvas (`ws_canvas_ai_told()`) and of read_canvas (`ws_canvas_ai_present()`). A person's canvas in the channel is read the same way.
- Until #23023 edit_canvas and read_canvas told the message alone: in a channel a canvas of an earlier answer had no video, and the person was asked for a file id.
- A message's number given as `file` is refused with one sentence that names read_canvas. It is the same sentence for every file the person may not open.
- The id opens nothing by itself: make_video asks the rights of the file each time, and of everybody who reads the answer (`ws_ai_made_from_open()`).

## Which other tools take a file of a channel?
- None that lacked an id (looked through 2026-12-28): a picture or video the assistant made is told with its file id in the channel's lines (`assistant-channel-made-cards.md`); view_image and the canvas and live page tools take the message's number; a post's or a product's picture never takes a file attached in a channel (`assistant-stored-picture.md`).

Related: agent-canvas-assistants.md, assistant-background-pieces.md

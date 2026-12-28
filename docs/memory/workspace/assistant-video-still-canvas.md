---
name: assistant-video-still-canvas
description: make_video refuses a canvas that does not move: what counts as moving, and why the length of the scenes does not say it
---

## Which canvas is refused as still?
- One with one scene, no layer or group with motion, no video clip or animated picture, and no sound that is heard. `make_video` answers "The canvas does not move" and nothing is made (`ws_talk_video_total()`, `includes/workspace/assistant_talk_pieces.php`).
- As the editor's Save animation asks it (`animMoves()`): a picture with music is a video. A sound the server cannot tell of counts as heard.
- A base move (zoom, pan) is a photo's alone; on a canvas nothing is drawn of it, so it does not count.

## Why not by its length?
- `pg_picture_motion_total()` is never 0: a document without `motion` lasts 5 seconds, so the refusal never came and five seconds of one picture were made (#22776). Whether something moves is asked of `pg_picture_motion_moves()` (`includes/fn/picture_motion.php`, twin of `M.hasMotion()` and `M.sceneCount()`).

Tests: `tests/picture_motion_test.php`, `tests/assistant_background_piece_test.php`. Related: docs/memory/workspace/assistant-background-pieces.md

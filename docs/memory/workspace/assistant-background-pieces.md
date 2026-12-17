---
name: assistant-background-pieces
description: A talk's pieces drawn in the background (AC6): make_video, the server's frame runs and ffmpeg, else the asker's open panel tab; the progress lines, the day a piece waits
---

## Who draws a piece?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): the server where the host can, else an open panel tab in the background, pictures and videos alike.
- `includes/workspace/assistant_talk_pieces.php`. A piece is a talk's picture the server left pending (`assistant-picture-card.md`) or a video from `make_video`. `ws_talk_piece_way()`: a video goes to the server only when Imagick draws its every part (`pg_image_draw_film()`), ffmpeg makes its format, its frames fit and its sounds are read on disk; anything else, and every pending picture, is a tab's.
- As a translated video (`core/picture-text-animation-video.md`): the server paints PNG frames and joins them with `pg_ffmpeg_video()`; a tab, the Save animation's renderer.

## What is make_video?
- Pinegrap AI's talk tool (beside draw_picture): `file` (a canvas the asker may view, `pg_folder_view_access()`), `format` mp4 or webm, `name`. The canvas as it is then is kept in `data/assistant_talk/piece-<id>.json`, so a later edit does not change the video. Work row "Started a video".
- Claude has no route for it yet.

## What limits does a video keep?
- On both ways the server's own (`ws_talk_video_limits()`): 450 frames, 200 M frames times pixels, ffmpeg's 60 s and 256 MB. 30 frames a second, fewer for a longer canvas (`ws_talk_video_frames()`), never under 12: at most 37 s. The edge is the board's, at most 1280, smaller where 300 frames would pass the footage (a 10 s 16:9 video is 1088 × 612).

## Where are a person's pieces listed?
- `data/assistant_talk/pieces-<user id>.json` (flock): only that person's tab reads it, so nothing waits on another person's browser. No table.
- A piece waits 24 hours (`WS_TALK_PIECE_WAIT`); then it is ended and its request's work list says "Not drawn: no panel tab was open." A tab's failure says "Not drawn: the panel tab could not draw it."; a video kept says "Drew a video" and the request's work file gets `videos` (file_id, width, height, ms, size, format, source) for its card (`assistant-result-cards.md`).

## How does a tab draw?
- `assets/js/pg_assistant_pieces.js` (in `pg_assistant.min.js`, before the talk): it runs only on the talk's own poll (`assistant_talk_sync`, AT4), no timer. The sync carries `drawing` (piece, done, failed) and answers `pieces`, the ones this tab may take: waiting, left to a tab, not held by another tab in the last 30 s (`WS_TALK_PIECE_HOLD`), so a tab closed mid-drawing leaves it to another.
- A waiting piece keeps `running` true, so an open column polls; a closed one asks nothing.
- `assistant_talk_piece` opens one (held; the document and the editor's configuration). A picture is painted as the Studio paints one and posted to the same action (`pg_design_ai_picture_take()`); a video goes through `PgImageEditor.parts.makePiece()` and the editor's upload as action `talk_piece` (`ws_talk_piece_upload_answer()`: own piece, its format by its bytes, 256 MB).

## Who carries the server's runs?
- The poll: `ws_talk_pieces_poll_run()` draws 6 s of the asker's server videos before answering. The hourly `ws_ai_job()` calls `ws_talk_pieces_job()` for everybody. A run that cannot finish leaves the video to a tab from its first frame.

## What does the work list show?
- `ws_talk_piece_rows()`, after the running request's rows: "The server is drawing · 124 / 300 frames", "This tab is drawing · …" with the note "It goes on while the tab stays open.", "Another panel tab is drawing · …", "Waiting for an open panel tab" (hourglass). `steps()` (`pg_assistant_cards.js`): `run` a spinner, `wait` an hourglass, `note` a quiet row.

## Tests?
- `tests/assistant_background_piece_test.php`: the way, the limits and edge, what is offered (never another person's), the day, the lines, the places. Sandbox (#15894): an MP4 by the server, a WebM and a pending picture by a tab.

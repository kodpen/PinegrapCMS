---
name: assistant-looks-at-canvas
description: After draw_canvas and edit_canvas an assistant gets the picture and a check of the drawing as text, and mends it within two rounds a request; the count's file; the API's warnings
---

## What does an assistant see of a canvas it drew?
- `ws_canvas_look()` (`includes/workspace/canvas_look.php`) adds to the answer of `draw_canvas` and `edit_canvas`: `look` (what to do now), `faults` (the check's sentences with the layer's id), `mend`, `shown`.
- An assistant that sees gets the server's picture with its next call, by the road of a 3D draft's look: `$state['images_asked'][]` with `drawn` (the version). It takes no place of the four pictures a request may carry. The asker's right to the message is asked when it is queued and again when it is read.
- The file is drawn over at every version, so `$state['drawn_now']` names the version it has and an older one is no longer sent.
- An assistant that does not see, or a server that did not draw it, gets the text alone, and the text says which.

## What does the check find?
- `ws_canvas_check($doc, $measure)` (`canvas_check.php`): `outside`, `edge` (words past the artboard), `wide`, `tall` (words against the shape they stand in), `covered`, `empty`; every scene; the layer named as the outline names it; words inside an svg layer too.
- No finding: a shape or picture that bleeds over the edge, a ground, a clipping mask and what it cuts, a hidden, moving or attached layer, a stripe or a marker behind words, a glow or a faint shape (`canvas-check-boxes-and-letters.md`). 2 px or 2 % over is let go.
- The server measures words with its own renderer where it can (`ws_canvas_check_server_measure()`); elsewhere they are estimated, a little short, so a small overflow is missed rather than invented.
- Empty picture frames stay with `canvas_empty_frames.php`; `ws_canvas_check_warnings()` joins both for the API.

## How are the two rounds counted?
- `includes/workspace/ai_look_rounds.php`, for the request and any thing it makes (`ws_look_take()`, thing `canvas:<file id>`): kept under `looks` in `data/assistant_talk/request-<id>.json`. No table.
- A round counts when an open look is answered by a change; a clean check costs none. `WS_LOOK_ROUNDS` 2, each adds `WS_LOOK_TURNS` 2 model turns to the request's own (`$state['look_turns']`).
- After the second the assistant is shown no picture and told to say what is left.
- A fault that stood before the request first touched the canvas is not the request's.
- An answer written in the same turn as a canvas to be looked at or mended is held back (`ws_ai_holds_answer()`).

## Where is it seen?
- The work's list: "Looked at the result", "Mended 2 things", "Looked twice; 1 thing left" (amber) with the finding and what reading it cost in tokens (`ws_look_row()`); the panel's column, the talk, the Studio's tab. A channel, which draws no list, gets `ws_look_summary()` under the answer.
- What is left stands on the design's card as its amber line (`ws_look_left()`), until the canvas is changed again.
- The tokens are the request's own, in the allowance as any call's.

## Over the API and MCP?
- `warnings` of the canvas routes carry the check; Claude's `…/requests/{id}/canvas` answers `look` and `warnings` with the same two rounds.

## And the canvas a person has open?
- The same check and rounds, on what their browser says (`assistant-canvas-live.md`).

## What does it cost?
- With a stand-in for the model: a clean drawing 2 calls instead of 1 when the assistant sees, 1 when it does not; one mended once 3 calls. A real model's figures are not measured.

## Tests?
- `tests/workspace_canvas_check_test.php`, `tests/workspace_look_rounds_test.php`.

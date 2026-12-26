---
name: assistant-canvas-live
description: change_canvas on the canvas a person has open is applied by their browser inside the request: the ask, who takes it, the wait and its ends, what the assistant is told, and what is late
module: image_editor
---

## What is it?
- The operations of `change_canvas` (Claude: `canvas-steps`) reach the open Artifact Canvas while the assistant works, not with its answer. Before, the assistant claimed changes the canvas had refused and never saw the result.
- Server: `includes/workspace/canvas_live.php`, loaded by its callers. Canvas: `assets/js/pg_image_editor_assistlive.js`, which wraps the Assistant tab's methods as the notes' part does.

## How do they reach the canvas?
- A line from a canvas that can says `canvas_live: 1` (kept as `canvas_asked.live`); any other is served as before, without a wait.
- The checked operations are left as `canvas_ask` in the request's work file. `assistant_talk_sync` names it (`canvas_asks`: key `<request>:<n>`, message) to the person who asked, no one else.
- The canvas asks nothing by itself: it listens to the talk's own reading (jQuery's `ajaxSuccess`) and answers only for lines it sent. An option of `pgAssistantTalk.mount()` would be the plainer way, once that script is free.
- Action `assistant_talk_canvas`: `take` (the first canvas gets them; that one again when the answer was lost), `done` (rows, outline with picture, the document without pictures), `gone` (closed). Only the asker, an open request, a talk they may read.
- Their rows stand under the answer of the request that ran them; a line can have two (a question first).
- They run through `assistRun()`: one undo step each, together undone by the answer's Undo, nothing saved. Not while something is dragged, in the language view or while the export dialog is open: the next reading tries again.

## How does the wait end?
- Not taken in 15 s (`WS_AI_SCREEN_WAIT`), or taken and silent for 25 s: the operations go with the answer's line, each with `ask`, its key; a canvas that ran them after all passes over them. The request's later calls do not wait (`canvas_late`).
- Closed: the call ends at once with an error and so do later ones; Claude gets 409 `not_canvas`. Stopped: within two seconds.
- One call at a time; a second one sent meanwhile is refused whole.

## What is the assistant told?
- `operations` (applied), `refused` (n and the canvas's own words), `layers` (named or new ones, as they are now), `look`, `faults` (Claude: `warnings`), and the picture with its next turn (`images_asked` with `after`; `canvas_now` drops the older ones). Claude reads `canvas-picture` again.
- Without vision: the refusals and the check, no picture. The check takes the words' size from the canvas's own measure.
- Rounds: the shared count (`ai_look_rounds.php`), thing `open:<message id>`; a refusal alone holds the answer of the same turn back but is no round.
- `canvas_asked`, the line's kept outline and its picture become the canvas as it is now, so a later call knows new layers and a run that starts over does not repeat the change. A line about chosen layers stays about them and what it added.

## What is in the picture?
- The canvas's own export of the line's scene (a photo's redaction drawn in), never the panel or a field.

## What does it cost?
- With a stand-in model a call took 0.1 s once the talk's reading came, up to 3 s after it (10 s once a request is a minute old).
- PHP's built-in server sometimes gives one worker both the long call and the reading: the wait then ends as late. It is the sandbox's, not the canvas's.

## Tests?
- `tests/assistant_canvas_live_test.php`.

Related: assistant-looks-at-canvas.md, assistant-talk-canvas.md, assistant-screen-look.md, assistant-canvas-picture.md, ui/image-editor-assistant-steps.md

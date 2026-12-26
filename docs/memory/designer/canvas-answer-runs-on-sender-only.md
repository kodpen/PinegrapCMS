---
name: canvas-answer-runs-on-sender-only
description: An assistant answer's canvas operations run only on the Artifact Canvas that sent the line it answers, never on a second canvas open on the same talk (#16619, PR #16680)
module: image_editor
---

## Which canvas runs an answer's operations?
- Only the canvas that sent the line the answer answers. A second Artifact Canvas open on the same talk reads and draws the same answer, with no rows and no "changes applied" line, and its document stays as it was.
- Before #16619 both ran it: `assistUnder()` checked only that the answer was newer than the talk's reading (`assistSeen`) and that this canvas had sent some line, so both canvases changed.

## How does a canvas know a line is its own?
- `pgAssistantTalk.mount()` takes `opts.sent(id)`: the talk calls it with `message_id` of each line it sent, before reading the answer. The canvas keeps what each line went with in `assistSent` by its id (per editor, kept across a change of assistant): scope, chosen layers, scene (`ui/image-editor-assistant-line-scene.md`).
- The server puts `asked` on every answer line: the `message_id` of the `ws_ai_requests` row whose `reply_message_id` is the answer (`ws_talk_extras()`, `includes/workspace/assistant_talk_cards.php`); 0 when no request answered it.
- `Editor.prototype.assistMine(item)` is true only for `asked` > 0 and in `assistSent`; `assistUnder()` runs a job only then. This covers Pinegrap AI's `change_canvas` and Claude's canvas-steps alike: both ride on the answer's `canvas`.

- The same holds for operations taken while the assistant works, of which the server gives one canvas only (`workspace/assistant-canvas-live.md`).

## What if the page is reloaded before the answer comes?
- The reloaded canvas has an empty `assistSent` and does not run the answer; the same as before, since `assistSeen` already skipped answers read on opening.

## Tests?
- `tests/assistant_canvas_test.php` `test_assistant_canvas_only_sender_runs`: two editors under Node, only the sender runs the job, once.

Related: ui/image-editor-assistant-steps.md, workspace/assistant-talk-canvas.md

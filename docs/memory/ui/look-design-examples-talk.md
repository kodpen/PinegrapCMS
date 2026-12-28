---
name: look-design-examples-talk
description: The pattern "Assistant talk" on Design examples (#16022): two sample talks mounted by pgAssistantTalk.mount() on data from the talk's own server shapers; opts.send keeps every request on the page
module: look_examples
---

## What does the section show?
- Under Patterns, after "Assistant work card": "Assistant talk", two holders at the Assistant column's width (`.pg-look-talk`, 22.5rem, the column's surface), as tall as their talk.
- At rest: an answer with its folded steps, the job's leave card ("For this job", "This time", "No"), the picture's card, the design's card with Download, the video's and the document's cards, two proposals and "Apply all (2)"; a later answer with "Leave given for this job · Take it back" and an applied card with Undo; the writing box with "+", the picker (two assistants), the context ring and Send.
- Also at rest: an answer with a page design, a setting, a flow draft, a task and an applied design, so every asking card stands there (`workspace/assistant-asking-cards.md`).
- While a request runs: a line taken into the work with its short answer, a line that waits, the work list with "The server is drawing · 124 / 300 frames" and "Waiting for an open panel tab", "Working…", and Stop.

## How is it drawn without copying markup?
- `pg_look_examples_talk_pattern($p)` prints only empty holders (`data-pg-look-talk` rest | running, the pane's id prefix in `data-pg-look-talk-id`).
- `pg_look_examples_talk_samples($now)` shapes the data as `assistant_talk_open` and `ws_talk_extras()` do, with the talk's own pure functions: `ws_talk_line()`, `ws_talk_work_rows()`, `ws_talk_leave_state()`, the picture, design, video and document card builders, `ws_talk_change_card()`, `ws_talk_bulk()`, `ws_talk_piece_rows()`, `ws_talk_context_view()`, `pg_assistant_panel_assistants()` and the panel's words. No file, talk or change is read; the pictures and the video are `assets/images/`.
- `pg_look_examples_talk_data()` prints it once as JSON; `design_examples.php` loads `pg_assistant.min.js` and mounts each holder with `pgAssistantTalk.mount()`, then `pause()`s it, so nothing is polled.

## Why does a button reach no talk?
- `mount()` takes `opts.send` (#16022): every request of the talk, a file's too, goes through it in place of api.php. The screen's sender answers `{status: error, message: "A sample: nothing is sent."}`, so Send shows the failed line with Try again and Apply shows the card's error.
- Not covered: the design's Download and the document's "Download as PDF" go through `pgAssistantPieces`, which keeps its own api.php sender; with the sample file ids the server refuses them (`ws_talk_design_reach()`), and the card says "The file could not be made.".

## What keeps it honest?
- `test_look_examples_assistant_talk` (both panes' holders, every part in the samples, the screen's sender and pause) and `test_look_examples_assistant_talk_sender` (no request in `mount()` passes the sender) in `tests/look_examples_test.php`.

Related: docs/memory/ui/look-design-examples.md, docs/memory/workspace/assistant-talk-overview.md, docs/memory/ui/assistant-writing-box.md

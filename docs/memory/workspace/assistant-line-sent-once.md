---
name: assistant-line-sent-once
description: A line to an assistant whose reply was lost is asked once (#22577): the column, the dashboard card and the Page Design Studio tab send it under a send_key; which lines are the same
module: assistant_panel
---

## What happens when the reply to a line is lost?
- The screen sends the line once more by itself after 1.5 s; "Try again" sends it under the same `send_key`. The server answers with the line that is already there (`panel-write-sent-again.md`), so the assistant is asked once.
- Before: the talk said the line could not be sent and "Try again" wrote it a second time.

## Which lines are the same?
- The column: the same assistant, words, request it goes on with, line it replies to, canvas notes and file, sent after a missing answer. The dashboard card: the same way (asked, or a job in a channel), assistant and words.
- The Studio: the same page, scope, part, words, attachments, mode and findings. The page's tree is not among them: when it was edited between the loss and "Try again", the kept answer is of the first tree.
- Another line sent in between, "New conversation" or an answer ends the key: the same words are then a new line. Two tabs have keys of their own.
- A refused line wrote nothing: its next try is really written. A refusal after a loss (the sign-in or the form token ended, the first call `still_running`) keeps the key.

## Where is it?
- Browser: `lineKeys()` in `pg_assistant_talk.js` (also exported for `pg_dash_cards_assistant.js`), `askOnce()` in `designer_ai.js`, which reads the talk again after a loss instead of drawing the kept card.
- No answer is: status 0, a 2xx that cannot be read, 502, 504, 520-529. A canvas's own talk (`opts.send`) sends through the Workspace, which has its key already.
- Server: `pg_panel_assistant_line_once()` in `includes/panel/assistant.php`; `ai_ask` in `includes/panel/designer.php`, for every request of the Studio's assistant (the other actions run as they are).
- Tests: `tests/assistant_line_sent_once_test.php`.

Related: docs/memory/workspace/panel-write-sent-again.md, docs/memory/ui/assistant-panel-talk.md, docs/memory/designer/designer-assistant-unreadable-answer.md

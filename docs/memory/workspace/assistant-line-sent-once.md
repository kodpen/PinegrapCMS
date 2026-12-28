---
name: assistant-line-sent-once
description: A line to an assistant whose reply was lost is asked once (#22577): the column, the dashboard card and the Page Design Studio tab send it under a send_key; which lines are the same
module: assistant_panel
---

## What happens when the reply to a line is lost?
- The screen sends the line once more by itself after 1.5 s; "Try again" sends it under the same `send_key`. The server answers with the line that is already there (`panel-write-sent-again.md`), so the assistant is asked once.
- Before: the talk said the line could not be sent and "Try again" wrote it a second time: the question was answered twice, a change was proposed twice.

Related: docs/memory/workspace/panel-write-sent-again.md, docs/memory/ui/assistant-panel-talk.md

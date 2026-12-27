---
name: assistant-screen-question
description: An assistant asks in the talk whether it may watch the screen, once in a conversation: when it is offered, who turns the switch on, what the answer brings, how it stands beside a job's own questions
module: assistant_panel
---

## When does an assistant ask to see the screen?
- When the person's question is about something on the panel or Workspace screen they are on and "Watch my screen" is off (owner, `workflow/decisions-made-product-389.md`). The card stands on the talk's stack (`assistant-question-stack.md`) with "Watch my screen", "Also as a picture" and "No".
- Pinegrap AI and a model assistant: the tool `ask_to_watch_screen`, no arguments. Claude: `screen: true` on its questions route (`claude-job-questions.md`). One set of rules for all: `includes/workspace/assistant_screen_question.php` (#21956).
- Offered only in the person's own talk, asked from a panel or a Workspace screen: not in a channel, a note, a task, a flow's job, the Studio (its tab has the eye button) or the Canvas, which reads no screen (`ws_talk_screen_ask_tools()`).

## Who turns the switch on?
- Only the person's press on Send with a yes. `ws_talk_screen_ask_follow()` does it from the browser's request that `assistant_talk_answers` hands over (signed in, CSRF token, own talk, field `watch`). An answer without that request turns nothing on and is told as a no.
- The column shows the switch on at once, and off again when the server refused the Send. Other tabs are told.

## What does a yes bring?
- The screen's text and fields go with the answers into the woken request, so the assistant reads them before its first words.
- "Also as a picture" goes through the browser's own sharing of the tab, asked in the same press. Refused, another tab chosen or no such browser: the text goes, the person reads why no picture came, and the assistant is told to work from the text.
- A screen marked secret gives neither text, field nor picture; passwords and secret fields never go (`assistant-screen-view.md`).

## Why once in a conversation, and where is that kept?
- A no, a question passed over and a stopped one all count; the assistant helps without the screen. A new conversation may be asked again, one taken up again may not.
- In `data/assistant_talk/asked-screen-<talk>.json` (line id => request id), compared with the conversation's parts; no schema. On the server, so a second tab and a reload keep it. When the question cannot be written, the mark is given back.

## How does it stand beside a job's own questions?
- It does not take the job's one round (`assistant-job-questions.md`): only with the screen in sight does the assistant know what is left to ask, so its own questions may follow in the woken request.
- After the job's own round it is refused, so a person is never stopped a third time. Nor after the job has made something (`begun`).

Tests: `tests/assistant_screen_question_test.php`.

Related: docs/memory/workspace/assistant-screen-look.md, docs/memory/workspace/assistant-screen-picture.md

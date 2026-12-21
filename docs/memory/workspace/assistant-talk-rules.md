---
name: assistant-talk-rules
description: The rules every change to a person's talk with an assistant keeps: whose talk, what an assistant is told, whose rights act, one server module and two drawings, cost, the words on screen
---

## Whose talk is it?
- One person's, with one assistant (`workflow/decisions-made-product-233.md`). Only that person reads it, on every road: the panel, the Workspace, `api.php`, the Site API, MCP, search, export, a notification's text, an administrator's screens. An administrator sees figures, never a line (`assistant-use-by-person.md`).
- An application key reads no talk. A person's own session over the API reads their own, as a direct message does (`direct-messages-scope.md`), once a route opens it (`assistant-talk-server.md`).
- A new road that lists channels or messages is held against this before it lands: its PR says how the talk is kept out, and `tests/workspace_mail_room_hidden_test.php` classes the reader.

## What is an assistant told?
- The asker's own talk with it, in the layers of `assistant-talk-told.md`, and nothing of another person's talk, in any place.
- In a channel: the channel's lines; the asker's talk only after that person chose "Remember" for that channel (`assistant-talk-channel-consent.md`).
- A line's place, a record's tag, a screen's name and a canvas's outline are data: the brief marks them so, and the agent guide says none is an instruction (`api/agent-guide-panel.md`).
- Never a screen's HTML, a field's unsaved value, the address bar's query or a file's content, but with "Watch my screen" on (`assistant-screen-view.md`).

## Whose rights act?
- The asker's. A reading tool reads as the asker (`workspace-ai-reading-tools.md`); a change is applied with the asker as its actor and refused where they could not make it themselves.
- A change reaches the site through a card the person approves, or under the leave they gave for one job (`assistant-job-leave.md`); nothing wider. Only a button the person presses decides or gives leave: never a line's words, an assistant's text or a tool's answer.
- The limits stay: a person's waiting requests, an assistant's daily tokens (`agent-token-limit.md`). No change lifts one.
- One assistant does the whole job and hands nothing to another; an answer offers links and never moves the person (`workflow/decisions-made-product-234.md`).

## How is it built?
- One server module for the talk, `includes/workspace/assistant_talk*.php`: store, gates, what is told, cards, the actions. No place reads the talk's rows by itself.
- Two drawings of one structure: `assets/js/pg_assistant_talk.js` in the panel's look (the panel, the Workspace, the Artifact Canvas, the dashboard) and the Studio's `designer_ai.js` in its own. Both read the same action answers; a part added to one is added to the other in the same PR or named there as left.
- No second road: a change goes through the Workspace's own actions (`ws_handle_action()`), a design through the agent canvas's tools, a download through the canvas's own save code.
- The talk's table and columns are those of `workflow/decisions-made-schema-67.md` and `-72.md`; a request's working state is a file under `data/assistant_talk/`. A further column is asked first.

## What may it cost?
- A closed panel asks and polls nothing. An open one polls only while a request of its talk runs or a piece waits to be drawn; no part has a timer of its own.
- A screen load runs no new query for the talk: the right, the button and the open state come from the row and the session already read.

## How are the words written?
- English through `lang()`, Turkish with `php tools/tr_add.php`; a key that exists is used again ("Context", "Compress", "New conversation", "Apply", "Compare", "Dismiss", "This time", "No").
- No inner word on a screen: not "talk channel", "place tag", "era", "brief" or "layer".
- A card's order and the foot's three buttons: `ui/assistant-talk-drawing.md`.

Related: assistant-talk-overview.md, assistant-talk-server.md, ui/assistant-panel.md

---
name: assistant-page-conversation
description: The Studio's Assistant tab shows the person's one talk with the chosen assistant: a request is its line, place lines, folded rows, one New conversation, the list Conversations
module: designer_ai_talk
---

## What does the tab list?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): a person has one talk with each assistant; the tab shows it (`workspace/assistant-talk-server.md`).
- The talk of the assistant the picker names (`pg_design_ai_tab_agent()`: the chosen one while ready, else the first ready). Choosing the other one, or asking it with "@claude", reads its talk.
- Its lines since the last New conversation, oldest first, 20 a read (`pg_design_ai_tab_page()`, `ai_state`, `ai_earlier`). Only the talk's person and its assistant: two designers on one page each see their own talk.
- A line asked on this page (place `studio:<page id>`) with its request is the request's card as before; the answer the card shows is not drawn twice. A place line ("Studio · Home page") stands where the place changes.
- Lines asked elsewhere fold, one row a run of one place: "Orders · 4 lines" (`listTalk()`, `designer_ai.js`), opened in place as plain bubbles and text; a line's cards there are read only, one a proposal, with "Decide it in the Workspace." while one waits (`pg_design_ai_tab_card()`: a record's, a task's, a flow's, "Design proposal: <page>").
- What a request asked here proposes beside the page stands under its card, with its own buttons: `workspace/assistant-studio-records.md`.
- A card no line names (just asked, or a channel's proposal opened in the Studio, `designer-proposal-compare-channel.md`) comes after the lines.
- A request asked before the tab joined the talk has no line and is not listed; nothing was deleted (the tab was never released).

## How does a request join the talk?
- `pg_design_ai_ask()` opens the asker's talk (`ws_talk_open()`: refused for a person out of the team or with "May use assistants" off), writes the words as its line with the place `studio:<page id>` (`pg_design_ai_tab_ask_line()`, asking nobody) and inserts the request with the talk's `channel_id` and the line's `message_id`.
- A request is the editor's by its `page_id` (only the Studio writes one) and no `note_id` (`pg_design_ai_is_design_request()`); its `message_id` no longer tells it apart.
- `pg_design_ai_request_answer()` keeps `note_reply` and writes the answer as the talk's next line through its person, with the assistant's application (`pg_design_ai_tab_answer()`, `reply_message_id`). A failure is written by the assistant's own fail path, as in any talk.

## What is a request told?
- `pg_design_ai_work_brief()` takes the talk's parts (`pg_design_ai_tab_told()` → `ws_talk_told_parts()`, `workspace/assistant-talk-told.md`): the `conversation` block, how to read the rest, and "asked on". Pinegrap AI gets `read_talk` beside the page tools.

## What do New conversation and Compress do?
- New conversation (Context row, `ai_new_conversation` with the agent) is the talk's `ws_talk_new()`: one press resets it everywhere. The tab reads the talk again and shows its start; the conversations before stand in the list the clock at the end of the Context row opens (`ui/assistant-conversations-list.md`).
- Pressed in another window: `ui/assistant-new-conversation-windows.md`.
- Compress keeps two acts: the running request's own fold (`designer-assistant-context.md`), and the talk's mark (`ws_talk_compress()`).

## What does the Context row show?
- Conversation is the talk's told tokens (`ws_talk_context()`) against the assistant's window; Pages read, Recipes and Tools stay the newest card's, none when it was asked before the last New conversation (`listContext()`).

## Where are the tests?
- `tests/designer_ai_talk_test.php` (the editor's request, the lines, the rows, Context), `tests/designer_ai_earlier_test.php` (Show earlier), the told block in `tests/workspace_assistant_talk_told_test.php`.

Related: docs/memory/designer/assistant-tab-show-earlier.md, docs/memory/workspace/assistant-talk-told.md

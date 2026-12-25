---
name: assistant-talk-line-edit
description: Edit on the person's own line of a talk with an assistant: the box, the hold while it is open, "Being edited, … is waiting", the "edited" mark, the site's run answering only saved words
---

## Where is Edit offered?
- On the person's own line of the talk only: the line's bar (pencil, after Copy) and its menu (after Copy), from `can_edit` of `ws_talk_line()`: the server's `can_edit` of the message, never on an answer or a quiet line (the owner's words of 2026-12-16 in `assistant-talk-line-bar.md`; built by #15850). No Delete.
- `ws_talk_line()` also carries `raw` (the words as written, the box's start), `edited` and `edited_time`.

## How does the box work?
- `startEdit()` in `pg_assistant_talk.js`: the line becomes a `.pg-assistant-box.pg-assistant-edit` across the column with Cancel and Save; Enter saves, Shift+Enter is a new line, Escape cancels. A redraw (the talk read every few seconds) keeps the box, its words and its caret.
- Save is the Workspace's `ws_edit` (`message_id`, `body`); the line comes back drawn with a small "edited" (`.pg-assistant-edited`, its time in the tooltip). An error stays under the box.
- An edit asks nobody again: `ws_message_ask_added()` returns early for a talk; a line already answered stays answered.

## What is held while the box is open?
- Opened while a request of the talk is open, the box calls `ws_edit_hold` (`message_id`), again after 20 s of typing; Cancel calls it with `release`. The server holds only the line's own open requests (`agent-edit-hold.md`); for any other line it holds nothing.
- `assistant_talk_open` and `_sync` carry `held`: the waiting assistant's name from `ws_talk_held_name()` while a request of the talk is held. The waiting line then reads "Being edited, {name} is waiting" with a pencil instead of "Working…".
- After a save the run starts over on the new words (Pinegrap AI, a model agent) or Claude's answer is refused as edited and the request is claimed again; the panel kicks Claude and reads the talk at once. A canvas line's outline and notes are told again (`assistant-talk-canvas-notes.md`).

## What keeps the site's own run from answering the old words?
- `ws_ai_deliver()` and `ws_ai_finish_fail()` read the request again and write nothing when `ws_edit_hold_site_refusal()` says `held` (the box is open: the request stays running and is run again once the hold ends) or `restarted` (a save queued it again, or another run took it since). Without it a run already in the model call wrote its answer to the words of before.
- Claude's `POST /workspace/claude/requests/{id}/fail` meets the edit as its answer does (`ws_edit_hold_answer_guard()`): 409 `editing` while held, 409 `edited` after a save, the request queued again.

## Where are the tests?
- `tests/workspace_assistant_talk_edit_test.php`.

Related: workspace/assistant-talk-line-bar.md, workspace/agent-edit-hold.md, ui/assistant-panel-talk.md

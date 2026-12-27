---
name: assistant-panel-talk
description: The panel Assistant column's states and words, the api.php actions assistant_talk_open/_send/_sync/_stop and assistant_panel_state, what they read, polling, focus and Escape
module: assistant_panel
---

## Which states and words?
- Reading: the loading line. Empty: picture, "What shall we look at?" and the sentence of the step file. Waiting: spinner "Working…", after 60 s "No answer yet. It will be here when it comes." Held: "Waiting: <reason>…" (`workspace/workspace-ai-allowance-asked-again.md`).
- Waiting while the person edits the line that asked: a pencil and "Being edited, {assistant} is waiting" (`held` of `_open`/`_sync`, `workspace/assistant-talk-line-edit.md`). Failed send: "That could not be sent. Please try again." (or the server's sentence) with "Try again". Nobody (only registered agents): "No assistant is switched on." and no box.

## What do the actions do?
- `assistant_talk_open` (assistants, newest lines or `before_id`, running, about; reads the talk and its bell line), `_send` (makes the talk on its first line with `ws_talk_open()`, then `ws_handle_action('ws_send')` with `place = panel`, the screen file and the record; `as_text`), `_sync` (lines after `after_id`, running), `_stop` (cancels the person's open requests of the talk with "Stopped by …").
- Handlers in `includes/panel/assistant.php`: session, token, then the Workspace gate; exempt, token rows of `pg_panel_actions()`.
- `assistant_talk_attach` ("+"): a file as the form part `file` with the line's words, through `ws_attach` with the place built as for `ws_send`: the Workspace's limits and refusals. A file over its limit is refused in the box first.
- `_send`'s place is `dashboard` when the dashboard's card sends (`pg_assistant_panel_place()`).
- Reads only through `includes/workspace/assistant_talk_view.php`: `ws_talk_find()` (behind `ws_can_read_channel()`, makes nothing), `ws_talk_page()`, `ws_talk_since()`, `ws_talk_open_requests()`, `ws_talk_stop()`.
- Polled only while a request of the talk runs (3 s, 10 s once late), with `ws_ai_kick` for Pinegrap AI; a send to Claude calls `ws_claude_kick`. A shut column asks nothing. Lines of another window: `assistant-column-place-kept.md`.

## Focus and keys?
- Opening puts the focus in the field; closing gives it back to the button (the account menu's button on a phone). Escape shuts it only below 1200 px. The talk is `role="log"` (not live); a new answer is said once in a polite live region.
- Over a modal window (Site Settings, any panel `dialog.dialog`), see `assistant-panel-over-window.md`: Escape closes the window, not the column; closing the column gives the focus back inside the window.

## Who learns of an answer while the column is shut?
- The process that writes an answer cannot read the session, so the open state is also a stamp a person, `data/temp/assistant_open_<user id>` (no table or column): `assistant_panel_state` writes or removes it, and `_open`, `_send` from the column (not the dashboard card's), `_attach` and `_sync` refresh it. Not refreshed for 60 s (`PG_ASSISTANT_PANEL_OPEN_TTL`) counts as shut.
- The Page Design Studio's Assistant tab keeps the same stamp (#16917): while in sight every call of it (`ai_state`, `ai_ask`, the `ai_status` poll) carries `assistant_open=1`; `pg_design_ai_panel()` hands it to `pg_assistant_panel_studio_keep()`, which writes through `pg_assistant_panel_mark()`.
- Coming into sight with the tab read already posts `ai_tab_open` at once (`shown()`). Leaving sight (another tab of the Studio's column, or the column shut: `hidden()` in `designer_ai.js`) posts `ai_tab_open` with `assistant_open=0`, which takes the stamp away. The tab never touches the panel column's session state.
- `ws_talk_answer_send()` calls `ws_talk_answer_notice()`: shut, `ws_notify(…, 'agent_answer', message 0)`, one unread line for the talk however many answers come; open, no inbox line, bell or push.
- The bell shows "Pinegrap AI answered you", place "Assistant", no word of the answer; its link `welcome.php#assistant` opens the column (`ws_talk_inbox_describe()`).

Related: docs/memory/ui/assistant-panel.md

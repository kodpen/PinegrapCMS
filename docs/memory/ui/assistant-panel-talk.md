---
name: assistant-panel-talk
description: The panel Assistant column's states and words, the api.php actions assistant_talk_open/_send/_sync/_stop and assistant_panel_state, what they read, polling, focus and Escape
module: assistant_panel
---

## Which states and words?
- Reading: the loading line. Empty: picture, "What shall we look at?" and the sentence of the step file. Waiting: spinner "Working…", after 60 s "No answer yet. It will be here when it comes." Failed send: "That could not be sent. Please try again." (or the server's sentence) with "Try again". Nobody (only registered agents): "No assistant is switched on." and no box.

## What do the actions do?
- `assistant_talk_open` (assistants, newest lines or `before_id`, running, about), `_send` (makes the talk on its first line with `ws_talk_open()`, then `ws_handle_action('ws_send')` with `place = panel`, the screen file and the record; `as_text`), `_sync` (lines after `after_id`, running), `_stop` (cancels the person's open requests of the talk with "Stopped by …"). Handlers in `includes/panel/assistant.php`: session, token, then the Workspace gate; exempt, token rows of `pg_panel_actions()`.
- `_send`'s place is `dashboard` when the dashboard's card sends (`pg_assistant_panel_place()`).
- Reads only through `includes/workspace/assistant_talk_view.php`: `ws_talk_find()` (behind `ws_can_read_channel()`, makes nothing), `ws_talk_page()`, `ws_talk_since()`, `ws_talk_open_requests()`, `ws_talk_stop()`.
- Polled only while a request of the talk runs (3 s, 10 s once late), with `ws_ai_kick` for Pinegrap AI; a send to Claude calls `ws_claude_kick`. A shut column asks nothing.

## Focus and keys?
- Opening puts the focus in the field; closing gives it back to the button (the account menu's button on a phone). Escape shuts it only below 1200 px. The talk is `role="log"` (not live); a new answer is said once in a polite live region.

Related: docs/memory/ui/assistant-panel.md

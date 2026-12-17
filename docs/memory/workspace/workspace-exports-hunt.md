---
name: workspace-exports-hunt
description: Bug hunt of the Workspace exports (2026-12-17): a channel's Markdown and print page, a note's Markdown, Word and print page, the notes zip vault; what was fixed, what read clean, what was left
---

## What was fixed?
- An MCP agent's answer in a channel export (Markdown and the API's) carried the stored first line "who answered through which tool" under the agent's name; the screen drops it. Now `ws_channel_export_row_body()` writes the text after it, for messages and decisions.
- A range that ended long ago read every newer message, 200 at a time, before reaching it: minutes on a large channel. Reading now starts at `ws_channel_export_start()` (the last message written by `to`); the files the same way. The route raises the time limit to 300 seconds.
- A note titled `aux.backup` or `LPT1.old` became a file Windows will not make (a device name before a dot); `ws_note_export_name()` now adds the id as it does for a bare `CON`.
- PR number: see the hunt's PR, `[iş] Bug hunt — Workspace channel and notes export`.

## What read clean?
- Access: `ws_screen_gate()` (no guest, no site member), `ws_can_read_channel()` on the channel and each discussion, direct messages and assistant talks refused, `ws_note_for(…, 'view')` and the notes lock on every single-note format, locked notes left out of the vault.
- Date range in the site's time zone, a clock-change day, the last day to 23:59:59; the 5,000 limit counting discussions; hidden and deleted messages out; tasks the reader may not see as their number only; anonymous polls carry no voter words.
- Content-Disposition: control characters and quotes gone from both names, non-ASCII sent as `filename*`; print pages escape every name and draw bodies through `ws_render_body()`; YAML front matter escaped.
- Vault: one name per file (case-insensitive), attachments under `attachments/<note id>/`, shared notes only by a share to the person.

## What was left?
- `ws_channel_decisions()` reads the newest 300 decisions, so an export of an older range of a channel with more loses the older ones.
- The notes exports write no audit line, while the channel export does: whether a person's own notes leaving is logged is a product question, not asked.

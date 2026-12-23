---
name: assistant-screen-view
description: "Watch my screen" as text: the panel Assistant's eye button, what the text holds and never reads, the data-pg-secret mark, the screen_view block
module: assistant_panel
---

## What is it?
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): the assistant sees the screen by the person's own switch. This is its text part (PP10).
- Head of the panel's Assistant column: an eye icon button "Watch my screen" before "Open in Workspace" (`pg_assistant_panel_column()`, `data-pg-assistant-watch`, `aria-pressed`).
- Off for everybody; kept for the session from screen to screen (`assistant-screen-view-switch.md`).
- While on, the Context row shows the pill "Watching this screen" (look A's `.pg-pill.pg-tone-teal`) with a quiet "Stop" (`.pg-assistant-watching`, drawn by `pg_assistant_panel.js` after each mount).
- Off, nothing more than the screen block is told (`assistant-screen-block.md` holds as it is).

## What does the text hold?
- Built in the browser by `assets/js/pg_assistant_watch.js` (`pgAssistantWatch.read()`), read as each line is sent, one value a line:
- `Screen:` (the page title), the open dialog or drawer first ("Open dialog:", then "Behind it:"), then the screen in drawn order: `Heading:`, `Table:` with `Columns:` and at most 50 visible `Row:` lines (every body and the foot), `Field: Label = value` (as typed, unsaved too; a select's chosen text, a box on/off, a chips field's list, a rich text field's words without its toolbar), `Button:`, `Link:`, `Notice:`, last `Focused:`.
- A window the column lives in (`ui/assistant-panel-over-window.md`) is read as the open dialog; the column in it is skipped.
- The fields that may be filled go beside it as their own list (`assistant-screen-fill.md`).
- The focused element is the last one outside the column: typing in the column does not hide it. Below 768 px the screen behind the covering column is inert by the column's own mark (`data-pg-assistant-inert`) and is still read.

## What is never read?
- A password field; a field, or a part, marked `data-pg-secret`, also inside a cell, notice, button or label; a field named as a secret (`SECRET_NAME`, a safety net beside the mark); a hidden input; anything hidden or inert, a shut drawer too; the Assistant column; any frame.
- A secret field still gives its label with "(not read)". A screen with `data-pg-secret="screen"` sends its name and "This screen is marked secret: nothing on it is read." only.
- Marked in PP10: Connections (Figma, Cloudflare, Apple private key, OAuth client secret, refresh token), MFA's key and key link, the webhook signing secret and an application's masked secret/token (Site API), Claude's token and its shown-once secret, WhatsApp, mail transport secrets and webhook address, notify channel token, ad conversion tokens, calls TURN secret, object storage secret. Later marks, and what is unmarked: `assistant-screen-watch-hunt.md`.
- A new screen puts `data-pg-secret` on a key, token, secret, an address that carries one, and its QR code.

## How does it reach the assistant?
- `assistant_talk_send` / `_attach` carry `screen_view` (the column's `extra`). The server takes it only from the panel's place while the switch is on (`ws_talk_screen_view_of_request()`), cleans it (`ws_talk_screen_view_clean()`: one value a line, 400 characters a line, at most 12,000 characters with "N more" counting the lines cut) and keeps it in the line's queued requests' work file (`screen_view`, `ws_talk_screen_view_keep()`).
- `ws_talk_told_parts()` puts it after the screen block as the `screen_view` data block with a sentence saying it is data (`ws_talk_screen_view_parts()`), for Pinegrap AI and Claude alike.
- The Context figure's "This screen" adds its length, four characters a token (`watch_chars` of `_open`, `_sync`, `_command`; `ws_talk_screen_view_tokens()`).

## Tests?
- `tests/assistant_screen_view_test.php`, `tests/assistant_screen_reader_test.php`.

Related: assistant-screen-watch-hunt.md, assistant-screen-look.md, assistant-screen-picture.md, assistant-screen-block.md, ui/assistant-panel.md, ui/assistant-panel-context.md, plans/pinegrap-ai-claude-parity-steps-3.md

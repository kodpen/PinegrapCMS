---
name: assistant-screen-fill
description: The assistant fills the open panel form: fill_screen, which fields the server lets through, the closed screens, the way of a fill from the look to the card, what builds on it
module: assistant_panel
---

## What is it?
- While "Watch my screen" is on, Pinegrap AI writes values into the fields of the open screen (AA14 of the plan assistant-actions). Values and nothing else: no save, no press, no move. The person saves.
- Tool `fill_screen` (`fields`: a list of key and value), offered as `look_at_screen` is (`ws_ai_screen_tools()`); also told in the brief with the block `screen_fields` (`ws_ai_fill_told()`, Pinegrap AI only).

## Which way does a fill go?
- The column sends `screen_form` with a line and `look.form` with a look: `pgAssistantFill.form(column)` (`assets/js/pg_assistant_fill.js`), JSON `{look, screen, title, fields: [{key, label, row, type, choices, more, screen}]}`. Kept as `screen_form` in the request's work file; the newest look replaces it.
- `ws_ai_fill_run($row, $given)` (`includes/workspace/ai_screen_fill.php`) checks and keeps `screen_fill`; `ws_talk_extras()` puts it on the answer's line as `fill`; `opts.under` of the panel's column (`pgAssistantFill.under()`) writes it once and draws the card (`assistant-screen-fill-writer.md`).
- The column reports what it wrote (`api.php assistant_talk_filled` → `ws_ai_fill_report()`, own request only), kept as `screen_filled`: after a reload the card reads the same, without "Undo", and the values are not sent again.
- Another tab of the same talk holds no form and first says "Nothing was filled": the writing tab tells it once the report is kept (`tellFilled()`), and it reads the line again. Another browser reads it when entered (`fillsToRead()`).
- The Studio and the canvas have no `under` for it: they show the answer's words only. The Workspace sends no fields, so nothing is filled there.

## Which fields may be filled?
- Only keys of the last look, of a type in `ws_ai_fill_types()`. Limits: 300 fields and 50 choices a look, 100 fields an answer, 20,000 characters a value.
- Never: what the watch does not read, a file, password, hidden, disabled or read-only field, a code field, a list's search, filters and rows, a toolbar's field, a form sent by GET, a field whose inline script sends its form.
- A value that is not among the choices read is let through and told to the model as unsure: another field may bring the choice. Rich text passes `pg_sanitize_rich_text()` (staff).
- Its answer names what is written by the screen's labels, and a name the screen has not is refused with the nearest (`workspace-change-field-labels.md`).

## On which screens is nothing filled?
- `ws_ai_fill_screen_closed()`: the list `ws_ai_fill_screens_closed()`, a name that speaks of a user, role, permission, password, key, sign-in, firewall, session, payment or backup, and every category of Site Settings but those in `ws_ai_fill_settings_open()`; a new category is closed until named there. A new security screen goes on the list. In the settings window the open category counts, not the screen under it.
- The list goes with the fill, and the browser checks it, the secret marks and the keys again before it writes.

## What do later steps build on?
- The product screen: `assistant-screen-fill-product.md`. Another part that is no plain field gets a type in `ws_ai_fill_types()` and a branch in `write()`, `raw()` and `restore()`, as its variants have.
- Claude in the talk: `assistant-screen-fill-claude.md`.
- Over MCP: a fill with no answer line has a card of its own with "Fill" and "Dismiss" (`assistant-asking-cards.md`), then the same `run()` (`assistant-screen-mcp.md`).

## Tests?
- `tests/assistant_screen_fill_test.php`; beside a person who types: `tests/assistant_screen_fill_hand_test.php` on `tests/helpers/assistant_fill_page.js`.

Related: assistant-screen-fill-rows.md, assistant-screen-fill-writer.md, assistant-screen-fill-product.md, assistant-screen-view.md, assistant-screen-look.md, ui/assistant-panel-cards.md

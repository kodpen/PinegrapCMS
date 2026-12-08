---
name: channel-table-window
description: The "Add a table" window of Insert › Table (OT3, workspace_table_window.js): Channel table, Small table in the message, Excel file; direct messages, phone sheet, refusals
---

## What opens it?
- Insert › "Table" in the channel's writing box opens "Add a table" in place of the old floating size picker (`tableWindow()` in workspace.js, `window.PGWsTableWindow.open()`). Drawing `channel-table-card-drawing.md`, board T1.
- A dialog; under 576 px a `drawer drawer-bottom` sheet as tall as it needs (`.ws-tw-sheet`, max 90vh). Rules in `backend_ws_table_card.src.css`; texts `ws_wtable_window_js_strings()` (`tw_*`), config `CFG.table_window` from `ws_wtable_window_js_config()` (both `wtable_card.php`). Tests `tests/workspace_table_window_js_test.php`.

## Which choices does it offer?
- Look A's choice cards (`pg-start pg-start-choice`), one under the other on every width (`.ws-tw-choices`): "Channel table", "Small table in the message", "Excel file", each with its muted line; pure `choiceKeys()`.
- Channel table: only in a public or private channel the person may post in, not a thread or an older era, and only when `CFG.table_window.channel` (member, Data tables and the card's column ready). It is chosen when offered; else the small table is.
- Excel file: only where the paperclip offers its Office files (`officeHere`: `CFG.office`, may post, no direct message, thread or era).
- A direct message or group one: the small table only, chosen. Who may not post has no Insert button, as before.

## What does each choice do?
- Channel table: "Name" (needed; empty is refused in the browser), "Start with" ("An empty table" and `ws_wtable_starters()`), "Add sample rows" only for a starter with rows (`samplesShown()`). Picking a starter fills its name while the field is empty or still holds the previous starter's name (`nameAfterStarter()`). "Create the table" calls `ws_wtable_channel_new` (`channel-table-card.md`); on success the window closes and the channel syncs, the card shows.
- Small table: today's 6 × 6 size picker inside the window, 3 × 3 marked; a click on a size, or "Insert" with the marked size, closes the window, then `insertTable()` (the rich box then opens its table designer, as before).
- Excel file: "Create the file" closes the window, then `newOfficeFile('xlsx')` (posted and opened in the preview).
- Every result reaches the writing box only after the window has closed (`ui/dialog-result-after-close.md`).
- A result runs once: a double click on a size, "Insert" or "Create the file" closes the window and runs it once (`firstOnly()`), and Enter in Name while the create runs sends nothing (#14444).

## Where does a refusal go?
- Under its field, the window staying open (`refusalField()`): `starter` under Start with; a name refusal, the channel's table limit (`channel_id`) and anything else under Name.
- Once the window has begun to close (Cancel, Escape, the close button while the create ran), the page's message instead (`refusalPlace()`, #14444).
- The store does not refuse a name another table of the channel already has (OT3 sandbox, 2026-12-05): two "Sandbox leads" were made; the drawing's "taken name" refusal has no server rule behind it.

Related: docs/memory/workspace/channel-table-card-drawing.md, docs/memory/workspace/channel-table-card.md, docs/memory/workspace/channel-table-card-look.md, docs/memory/workspace/workflow-table-starters.md

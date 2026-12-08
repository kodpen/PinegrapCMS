---
name: bug-hunt-areas-table-window
description: Bug hunt of the "Add a table" window of Insert › Table (workspace_table_window.js), 2026-12-08, #14444: three faults fixed, what read clean
---

## What was looked at?
- `assets/js/workspace_table_window.js` whole, `ws_wtable_window_js_strings()` / `ws_wtable_window_js_config()` and the `ws_wtable_channel_new` path in `wtable_card.php` and `actions.php`, the window's rules in `backend_ws_table_card.src.css`, `tests/workspace_table_window_js_test.php`. Opened on a sandbox at 1440 and 390 px through Insert › Table, and driven with `PGWsTableWindow.open()` and stub hooks.

## What was fixed in #14444?
- Enter in "Name" while "Create the table" was on its way sent `ws_wtable_channel_new` again: two channel tables, each with its card. `createTable()` returns while the button is busy.
- A double click on a size, on "Insert" or on "Create the file" closed the window twice and ran its result twice: two tables in the message, two .xlsx files posted. `closeThen` runs only its first call (`firstOnly()`).
- "Cancel", Escape or the close button while the create ran: a refusal was written under Name in the window already removed, so nobody heard that no table was made. `refusalPlace()` sends it to the page's message once the window has begun to close.

## What read clean?
- The choice cards per box (`choiceKeys()`, the caller's channel/excel gates), the foot's word, "Add sample rows" and the starter's name (`samplesShown()`, `nameAfterStarter()`), where a refusal lands (`refusalField()`), every refusal text of the action, the whole card clickable through its label, arrow keys between the cards, Escape, the phone sheet (90vh, body scrolls, no sideways scroll), the config's gate (member, Data tables, card column), the strings.

## What was left, and why?
- While the create runs the busy button keeps no focus and the focus falls to the page; a refusal puts it back on its field. Small, left.

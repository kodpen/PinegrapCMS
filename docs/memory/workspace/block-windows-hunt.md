---
name: block-windows-hunt
description: Bug hunt of the writing box's block windows (frame, Checklist, Code block, Calculation, table window, Write a note): what was fixed, what read clean, what was left
---

## What did the hunt look at?
- The block windows of `assets/js/workspace_editor.js` (`modal()`, `windowMain()`, `openTable()`, `openChecklist()`, `openCode()`, `openCalc()`, `open()`, `fenceCheck`), the channel's "Write a note" (`write()` in `workspace_channel_notes.js`), the "Add a table" window (`workspace_table_window.js`), the table card (`workspace_table_card.js`) and their actions (`ws_calc`, `ws_note_channel_write`, `ws_note_channel_word`, `ws_wtable_channel_new` in `includes/workspace/actions.php`). PR #17136.

## What was fixed?
- ``` typed in a note's box opened the Code block window with "Add to the message" (fenceCheck passed no options, and `open()` dropped them for Checklist and Code block). Now `boxInsertLabel(options)` gives the box's word ("Add to the note") to every window a box opens.
- Checklist: an item of spaces only (a space typed in an empty row is kept as &nbsp;) was written as "- [ ]  ": an empty box in the message, or "- [ ]" as plain text when last. `checklistMarkup()` leaves it out like an empty item and trims an item's end.
- Calculation: the Decimals list offered 0–4 and the window read one figure only, while the server shows up to 6 (`ws_calc_block_options()`). A block written with 5 or 6 decimals opened on "Automatic" and an Update dropped them. Now 0–6 (`CALC_MAX_DECIMALS`, `calcDecimalChoices()`), more than 6 read as 6.
- Tests: `tests/workspace_block_windows_hunt_test.php`.

## What read clean?
- `modal()`: the closing question, `finish()` after the close, the head's state; the table window's model, history, paste (`tableClipboardRows()`, `tablePaste()`), moves, fill down, total row, `tableOut()` and its `\|` escape round trip; the Code window's ``` escape; the calculation's unit cleaning; the "Add a table" window's double-click guard, refusals and closing rule; the table card's text (all through `textContent`); the actions' channel gate (`ws_action_channel(…, 'post')`).

## What was left?
- "Write a note": the head's name is "Untitled note" as a real name, not a placeholder, so an untouched rename keeps the title empty and Save says "Write a title." (as `write-note-window.md` describes it; a placeholder name would be a behaviour change).
- The writing box's bottom edge under `.ws-nb-tools` (`write-note-window.md`) was not changed.
- Typing ``` and closing the Code block window loses the three backticks typed.
- A code block's settings after its language (```` ```js title ````) are dropped when the window updates it.

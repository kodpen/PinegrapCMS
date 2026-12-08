---
name: workspace-hash-list
description: Plan (owner 2026-12-09): the # list of Workspace writing boxes in a new make-up, a Message kind found by number, Ctrl+F searching the channel, find and replace as a bar; HP1 to HP3
---

## What is asked?
- Owner (2026-12-09, `workflow/decisions-made-workspace-66.md`): the `#` list gets a Message kind where a message is found by its number; the list is made modern; the better way for Ctrl+F is the architect's to choose; the find box's place and look are remade.
- Today `drawPicker()` draws the kinds as chips in one sideways-scrolling row and, until something is typed, only a sentence (`workspace/workspace-mention-picker.md`).
- A message is referenced only by Copy as reference or a paste (`workspace/message-reference-tag.md`); told "message 1208", a person cannot reach it.
- Ctrl+F in a message box opens find and replace, which reads only the text being written (`workspace/workspace-editor-find-replace.md`): to a word of the channel it answers "No matches".

## HP1 (M): the list's new make-up
- The `#` list as `workspace-hash-list-screen.md` describes it (drawing `workspace/workspace-hash-list-drawing/hash-list.html`, boards 2, 3, 5, 8), in every box that uses `drawPicker()`; the `@`, `:`, `;` and `/` lists keep their content and take the new frame, row and foot.
- `ws_ref_search()` also answers a row's end text (total, stock) and its status with a tone, where the kind has them.
- "Recent": the last three records the person tagged, in `localStorage` per site and person; no table.
- Tests under Node: grouping results by kind, the recent list's order and cap, the kind word typed with a space; `tests/workspace_picker_place_test.php` stays green.

## HP2 (M): the Message kind
- Board 4. A kind of the list only: not in `ws_record_kinds()`, no drawer, change or customer; the client adds it first among the kinds where message tags are on; its words `mesaj`, `message`, `msg`.
- Panel action `ws_message_ref_search` → `ws_message_ref_search($viewer, $query, $channel_id)` in `includes/workspace/message_refs.php`. Digits (`ws_ref_search_number()`): the message with that number, then the channel's messages whose number starts with them. Words: `ws_message_search()` narrowed to the channel. Nothing typed: the channel's ten latest.
- Only what the reader may read (`ws_can_read_channel()`), never a deleted or hidden message; rows shaped as the `message` of `ws_message_refs_resolve()`.
- Enter puts `<#message:N>` into the text. "Go to the message" (the row's arrow button, Shift+Enter) opens it and puts nothing: `jumpTo()` in the same channel, else `workspace.php?channel=C&message=N`.
- Tests, red first (`tests/workspace_message_ref_test.php`): a number in a channel the reader reads and in one they do not, a deleted one, a prefix, words, nothing typed.
- The step corrects "no # picker" in `workspace/message-reference-tag.md`.

## HP3 (M): Ctrl+F searches the channel; find and replace as a bar
- A channel's or discussion's message box: Ctrl/Cmd+F opens the search palette narrowed to that channel (`workspace/workspace-channel-search-scope.md`), whatever the box holds; a one-line selection goes in as its words.
- Find and replace in a message box moves to Ctrl+H (Cmd+Shift+H on a Mac). Notes, the expanded box and the drawers' boxes keep it on Ctrl+F and take Ctrl+H too.
- The floating tip becomes the bar of boards 6 and 8; in a message box its "No matches" gains "Search in #channel".
- The shortcut sheet (Ctrl+/) names both; `tests/workspace_editor_find_test.php` holds the wiring; the step corrects `workspace/workspace-editor-find-replace.md`.

## What do the steps keep?
- One after the other; each a screen step checked on a sandbox at 360 px and wide, dark and light.
- The list's place (`pickerPlace()`, `fitPicker()`), the typed kind words, the tags and what each reader may see.
- Memory: HP1 rewrites the chip part of `workspace/workspace-mention-picker.md`; HP3 deletes this plan and its screen file; the drawing stays. No `[NEW]` line.
- Claim as `[plan:workspace-hash-list] HP<n> — <topic>`.

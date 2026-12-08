---
name: workspace-hash-list
description: Plan (owner 2026-12-09): the # list of Workspace writing boxes in a new make-up, a Message kind found by number, Ctrl+F in an empty message box searching the channel; HP1 to HP3
---

## What is asked?
- Owner (2026-12-09, `workflow/decisions-made-workspace-66.md`): the `#` list gets a Message kind where a message is found by its number; the list is made modern and better; Ctrl+F finds text.
- Today `drawPicker()` draws the 22 kinds as chips in one sideways-scrolling row with a scrollbar and, until something is typed, only "Type to search every kind of record, or pick one." (`workspace/workspace-mention-picker.md`).
- A message is referenced only by Copy as reference or a paste (`workspace/message-reference-tag.md`); a person told "message 1208" has no way to reach it.
- Ctrl+F in a message box opens the box's find and replace, which reads only the text being written (`workspace/workspace-editor-find-replace.md`): pressed to find a word in the channel, it answers "No matches".

## HP1 (M): the list's new make-up
- The `#` list as `workspace-hash-list-screen.md` describes it, in every box that uses `drawPicker()`; the `@`, `:`, `;` and `/` lists keep their content and take the new row and foot.
- "Recent": the last five records the person picked, kept in the browser (`localStorage`, per site and person); no table.
- Tests: the pure parts under Node (grouping results by kind, the recent list's order and cap, the kind word typed with a space), `tests/workspace_picker_place_test.php` still green.

## HP2 (M): the Message kind
- A kind of the list only: not in `ws_record_kinds()`, no drawer, change or customer; the client adds it first among the kinds where message tags are on.
- Panel action `ws_message_ref_search` → `ws_message_ref_search($viewer, $query, $channel_id)` in `includes/workspace/message_refs.php`. Digits (`ws_ref_search_number()`): the message with that number, then the channel's messages whose number starts with them. Words: `ws_message_search()` narrowed to the channel. Nothing typed: the channel's ten latest.
- Only what the reader may read (`ws_can_read_channel()`), never a deleted or hidden message; rows shaped as the `message` of `ws_message_refs_resolve()`.
- Enter puts `<#message:N>` into the text. "Go to the message" (the row's arrow button, Shift+Enter) opens it and puts nothing: `jumpTo()` in the same channel, else `workspace.php?channel=C&message=N`.
- Tests, red first (`tests/workspace_message_ref_test.php`): a number in a channel the reader reads, in one they do not, a deleted one, a prefix, words, nothing typed.
- The step corrects "no # picker" in `workspace/message-reference-tag.md`.

## HP3 (S): Ctrl+F in an empty message box
- A channel's or discussion's message box with nothing in it: Ctrl/Cmd+F opens the search palette narrowed to the channel ("Only in #channel", `workspace/workspace-channel-search-scope.md`).
- With text in the box, and on every other Editor surface: find and replace as today; its "No matches" line gains a button "Search in #channel" that opens the palette with the query.
- The shortcut sheet (Ctrl+/) names both. `tests/workspace_editor_find_test.php` holds the wiring.

## What do the steps keep?
- One after the other, each a screen step with its sandbox check at 360 px and wide, dark and light.
- The list's place and size (`pickerPlace()`, `fitPicker()`), the typed kind words, the tokens and what each reader may see.
- Memory: HP1 rewrites the chip part of `workspace/workspace-mention-picker.md`; HP3 deletes this plan and its screen file. No `[NEW]` line.
- Claim as `[plan:workspace-hash-list] HP<n> — <topic>`.

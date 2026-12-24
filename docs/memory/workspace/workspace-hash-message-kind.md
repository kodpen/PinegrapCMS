---
name: workspace-hash-message-kind
description: The Message kind of the # list (PR #14696): a message of the box's channel found by its number, its words or as the latest, tagged as <#message:N> or gone to with Shift+Enter
---

## Where is it offered?
- In a channel's or a discussion's message box only: `hashTypes(field)` in `assets/js/workspace.js` puts it first among the kinds when the box has a channel and takes message tags (`PGWsEditor` option `messageRefs`). Notes, tasks and the drawers' boxes do not get it.
- A kind of the list only: not in `ws_record_kinds()` nor `ws_ref_types()`, no drawer, change or customer. Its words: `mesaj`, `message`, `msg` ("#mesaj 120"). Tone violet, icon `bi-chat-left-text`.
- Words typed with no kind never search messages: only inside the Message kind.

## What does it search?
- Panel action `ws_message_ref_search` (q, channel_id) → `ws_message_ref_search($viewer, $query, $channel_id)` in `includes/workspace/message_refs.php`.
- The box's channel must be readable (`ws_can_read_channel()`) before any message is read; else nothing.
- Digits, with or without `#` (`ws_ref_search_number()`): the message with that number, then the channel's messages whose number starts with them, newest first; eight rows.
- Words: `ws_message_search()` narrowed to the channel (its discussions too); eight rows. They are found over a line end, doubled blanks and bold marks, as Ctrl+K finds them (`ws_palette_text_sql()`, #19525); on 7,000 messages the query takes 85 ms, with a Turkish i in the words 175 ms (30 and 60 before). Nothing typed: the channel's ten latest.
- Every row goes through `ws_message_refs_resolve()`; only those it shows are kept (`ws_message_ref_search_rows()`): a message of a channel the reader does not read, a deleted one, one the reader deleted for themselves and a system line ("… joined the channel", kind `system`; the latest and the number queries skip it in SQL too) are left out. A row is the tag's `message` (id, channel_id, place, sender, time, kind, file_kind, poll, text).

## How is a row drawn?
- `hashMessageRow()`: the first words, a file's name on the file tile, or "Poll: " and the question on the poll's violet tile; else the sender's face (a person of `BOOT.people` by name, or initials). Detail `#120 · sender`, the number bold, typed digits marked; the time at the end.
- "Go to the message" (`.ws-hash-go`, `bi-arrow-up-right`) shows on the current or hovered row, on every row under 576px where the time joins the detail (`.ws-hash-when`). It is a span, not a button: the row is a button.
- The key line adds "Shift Enter to go to the message" while the kind is picked.

## What do Enter and Shift+Enter do?
- Enter or a click: `<#message:N>` goes into the text as the chip "Message #N" (`bi-chat-quote`), as a pasted reference does; the pick joins Recent and is drawn again from its kept `message`; its time is said again from the kept `timestamp` each time (`hashMessageWhen()`, in the site's zone `CFG.timezone` as the channel's times), as the search's label held only on its own day.
- Shift+Enter or the arrow: `hashMessageGo()` closes the list and writes nothing; the channel open on the screen scrolls to the message (`jumpTo()`), another channel opens at it, off the channels screen `workspace.php?channel=C&message=N` is followed (`messageLinkGo()`).

## Tests?
- `tests/workspace_message_ref_test.php`: what is typed, the rows kept (readable, hidden, deleted, once each, cut), the right before any read. `tests/workspace_hash_list_test.php` under Node: the kind first and only in a message box, its words, the row's parts; the wiring.

Related: docs/memory/workspace/workspace-hash-picker.md, docs/memory/workspace/message-reference-tag.md, docs/memory/workflow/decisions-made-workspace-66.md

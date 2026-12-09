---
name: bug-hunt-areas-workspace-hash-list
description: Bug hunt of the Workspace # list and its Message kind (2026-12-09): Recent lost message picks and showed a stale time; what read clean, what is left
---

## Which area was it?
- The `#` list of the Workspace writing boxes and its Message kind, landed the same day (HP1 #14682, HP2 #14696): `includes/workspace/refs.php` (`ws_ref_search()`, `ws_ref_search_grouped()`, `ws_ref_search_row()`), `includes/workspace/message_refs.php` (`ws_message_ref_search()` and its helpers), the list's functions in `assets/js/workspace.js` (`hashKinds()` to `hashKindSet()`, `recordQuery()`, `drawPicker()`, `pickerKey()`), the `.ws-hash*` rules of `backend.src.css`.

## What was fixed?
- Recent lost every message pick as soon as anything else was tagged: `hashRemember()` read the kept list through `BOOT.ref_types`, which has no Message kind, before adding the new pick. The list is now kept over every kind (six entries) and each box narrows it when it draws it (`hashRecentKept()`); a pick in a note no longer wipes the messages either.
- A message in Recent showed the time label the search gave when it was picked ("14:05"), so days later it read as today. The row keeps the message's `timestamp` and Recent says it again at drawing, in the site's zone `CFG.timezone` as the channel's times (`hashMessageWhen()`: time, "Yesterday" and time, day and time, date). A pick kept before this fix has no moment and shows no time.
- Tests: `tests/workspace_hash_list_test.php` (`recent_keeps_messages`, `recent_message_time`), red first.

## What was read and found clean?
- Server: the Message kind checks the box's channel before any read; by number the exact message may be of another channel the reader reads (the plan's test asks for it); every row goes through `ws_message_refs_resolve()`; the prefix SQL takes digits only; the grouped search needs two characters; each kind's SQL escapes the words.
- Client: the answer of an older query is dropped (`asked`/`type` check); the typed kind word is replaced with the sigil kept (`pickerStart` is the `#`); Tab narrows, Shift+Enter goes and writes nothing, Backspace in an empty query takes the kind off; the arrow keys walk rows and cells in the drawn order; marks are text nodes, nothing is read as markup.
- CSS at 576 px and under: the go button on every row, the time in the detail, the kinds as a sliding strip.

## How was it seen on the screen?
- Sandbox (1440 and 390 px, light and dark): a message and a task tagged, then `#`: both in Recent (before the fix only the task); the message moved three days back reads "06.12 12:33", the channel's own time, with the browser in UTC; no console error.

## What is left, and why?
- Not changed: the words search needs two letters (`ws_message_search()`), and a query of four words or more closes the list (`recordQuery()`); both are the list's rules from before the Message kind.

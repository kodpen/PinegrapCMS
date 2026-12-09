---
name: workspace-hash-picker
description: The # list of Workspace writing boxes (PR #14682): Recent, kinds as cells, a picked kind, words grouped by kind, a row's end and status pill, the key line
---

## What does `#` show before a word?
- "Recently tagged": the last three records tagged from the list, newest first, the kind's name first in the detail; left out while there is none. Kept in `localStorage` (`ws-hash-recent:<panel path>:<user id>`), never on the server.
- Six are kept over every kind, Message too; each box draws the three latest of the kinds it offers (`hashRecentKept()`), so a pick in a note no longer wipes the message picks (fixed in the hunt PR, `workflow/bug-hunt-areas-workspace-hash-list.md`); a kind the reader may no longer tag is dropped (`hashRecent()`, `hashRemember()`, `hashRecentAdd()`).
- "Kinds": every kind of `ws_ref_types()` as a cell, tile over name, a grid of eight (`hashKinds()`: the drawing's order and tone, an unnamed kind last in gray); in a message box Message first (`workspace-hash-message-kind.md`). A phone: one strip sliding sideways. One letter typed still shows this; two start a search.

## How is a kind picked, and taken off?
- A cell by click, Enter or Tab, its word and a space (`hashTypedKind()`, "#sip 11"), or Tab on a found row. The head then holds the kind as a quiet button with ×; the list shows its latest eight (`ws_ref_search()` with an empty query).
- × or Backspace in an empty query goes back (`hashKindSet(field, 'all')`). A kind from a typed word loses the word in the text too, else the next key brings it back; deleting the word itself also drops the kind (`pickerKindTyped`).
- Nothing found inside a kind: "Nothing matches “…”." and "Search every kind".

## What do words with no kind show?
- `ws_ref_search` with `type=all&per=10` answers `ws_ref_search_grouped()`: up to ten of every kind. `hashGroups()` draws three each under the kind's label (`role="group"`, `aria-labelledby`), its count (`9+` at ten) and "Show all" when more came. Titled blocks follow under "Titled blocks". Without `per` (the command popup, the palette, the assistant) the old mixed answer stays.
- The rows before an answer stay dimmed (`.is-waiting`) while the next is awaited; "Searching…" only when none are shown.

## What does a row carry?
- `ws_ref_search()` rows add `detail` (meta without the end), `end` (total, price, balance, amount, a booking's time, a task's due day) and `status` `{label, tone}` (`ws_ref_search_row()`); `meta` is unchanged for its other readers. The tone comes from the stored code (`ws_ref_status_tone()`); a status with no tone (a user's role) stays in the detail.
- The resolver (`ws_refs_resolve()`) sets `end` and `tone` through its `$finish` closure for order, product, product group, offer, cart quote, current account, invoice, delivery note, cash receipt, e-invoice, sales quote, booking and task.
- The typed words are marked (`hashMarked()`, folded with `foldText()`).

## What do the other lists take?
- `@`, `:`, `;`, `/` keep their content in the same frame (`.ws-picker.ws-hash`: float surface, blur, menu corner, 34rem) and row fill, with a key line "↑↓ to move, Enter to choose, Esc to close"; the `#` list adds "Tab to narrow to the kind" while no kind is picked. The command argument popup keeps its own line. No key line on a touch screen or under 576px.

## How was it checked?
- `tests/workspace_hash_list_test.php` (tones, row parts, grouping, recent order and cap, typed kind, cell order under Node; the wiring). Sandbox, 2026-12-09, 1440 and 390 px, dark and light: `#`, a cell by keys, Backspace, `#sip `, a pick then Recent, `#urun zzzqqq`, `#sa`, `@`, `/`; no console error.

Related: docs/memory/workspace/workspace-mention-picker.md, docs/memory/workspace/workspace-hash-list-drawing.md, docs/memory/workflow/decisions-made-workspace-66.md

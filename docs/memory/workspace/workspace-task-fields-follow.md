---
name: workspace-task-fields-follow
description: Boards, lists, the open task and its card messages follow a field changed in the window "Task fields" at the save; what a person is doing stays
---

## What follows a change in the window "Task fields"?
- A switch, rename, move or delete of a field and a renamed, recoloured or removed choice show at the save, not at the window's close: the channel's Board and its List, the Tasks tab, My Tasks' Board and List, the tasks of a record's window, the open task's part "Fields", the task cards of the open conversation and its discussion (PR #19938).

## How?
- `PGWsTaskFields.follow(node, read)` (`workspace_task_fields.js`): a screen that shows fields registers how it is read again, for as long as `node` is in the page. `read(channelIds)` answers a promise, null (nothing to read) or false (busy: asked again after a second).
- One round of readings at a time: the saves made meanwhile are read together by the next round, so ten saves never read side by side.
- A new place that shows a task's fields registers here (`tests/workspace_task_fields_follow_test.php` counts them).

## What of the person's other tabs, and of other people?
- The same person's tabs hear it from the browser (localStorage `ws-task-fields`), with no request; a hidden tab reads when it is looked at.
- Another person with the Board tab open: the board's stamp (`ws_channel_board_stamp()`) holds the fields. The Tasks tab, which only a guest's room has, asks for the same stamp now, and so follows a changed task too.
- Another person with the conversation open: `ws_task_field_cards_touch()` stamps the newest 40 (`WS_TASK_FIELD_CARDS_TOUCHED`) card messages of the tasks holding a value of the field, in the channel and its discussions, and their next look brings them. Nobody's look reads more while nothing changed. No task's `updated_at` moves.
- The tab that made the change, and the person's others, ask by name for every card they hold (`cards` of `ws_sync`, 200 at most).
- Another person's My Tasks, record window or open task has no regular look: it follows when it is next read.

## What does a reading leave alone?
- A card in hand, a column's menu or "Add a column" open: the board waits (`inHand()`). A line half typed at a column's foot, an open card menu, the filters, the scroll and the focused card stay.
- A list keeps its rows until the new ones are here (`taskListInto()` answers `again()`), then its focused row (`parts.keepRow()`). The Board tab's look reads the List the same way; before, it emptied it and lost the scroll.
- The open task: only the part "Fields" is drawn again; a box being typed in keeps text and caret, an open picker or "Add a field" is waited for.
- The window: the pressed switch or "⋯" keeps the focus.

## Why did a card show an old value after a visit to the Board tab?
- `replaceTaskCard()` changed the drawn card only; the messages held now take the markup too.

## Why does the same refusal show twice?
- Two presses within five seconds: the Workspace's `toast()` passes `sticky: false`, and `pgToastMake()` (`backend.src.js`) leaves out a repeated notice only when it is sticky. Shared notice code, not the window's.

Related: docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-task-fields-badges.md, docs/memory/workspace/workspace-task-fields-card-parts.md

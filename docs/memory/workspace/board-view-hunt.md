---
name: board-view-hunt
description: The bug hunt of a channel's Board view (columns, cards, covers, task drawer; 2026-12-11): two keyboard faults fixed, issue #14997 opened, what read clean
---

## What did the hunt read?
- `assets/js/workspace_board_channel.js` (Board view, toolbar, column menu, keyboard moves), `workspace_task_read.js` (the drawer's saves and Files), `workspace_task_fields.js`, `workspace_task_labels.js`, `workspace_task_time.js`, `includes/fn/ws_task_files.php`, `includes/workspace/channel_board.php`, the `ws_channel_board`, `ws_task_stage`, `ws_task_status`, `ws_task_cover`, `ws_task_labels` actions and `GET /workspace/channels/{id}/board`.
- On a sandbox at 1440 and 390 px, light and dark: an empty column, the longest title, a card with every part (cover, labels, due, steps, clip, people, bell), a task with a video alone, a failed save, a role-3 member without the right to change a task.

## What did it fix?
- Focus after a new reading: `draw()` gave the focus back to the last card ever focused, so typing in "Search the cards" after a card had been opened moved the focus to that card mid-word. Now only the card holding the focus as the board is drawn gets it back (`focusedCard()`).
- A card picked up with Space and left with the mouse stayed in hand: `stamp()` waits while a card is lifted, so the board took no live change until the page was loaded again. The card's blur now puts it back as Esc does, and `draw()` holds no card in hand.
- Tests: `tests/workspace_board_view_hunt_test.php`.

## What was left as an issue?
- #14997: "Done in the last 7 days" pressed on By person, By date or By label shows empty columns (those groupings hold open tasks only) while the figure counts the finished ones; what it should show is a product decision.

## What read clean?
- Moves by status, own column, person, date and label; "Nobody yet" and "No label" drops as memory describes them; a refused move (`k.fail`, the card stays).
- The drawer's failed save (the old value back, the store's sentence under the row); a read-only drawer for who may not change the task; the field rows' save and refusal.
- Covers: a video is never a cover (`ws_task_file_is_picture()`), so a video-only task shows the clip and its MP4 tile; "Use as cover" and its second press.
- The board stamp moves on notes, columns, labels and fields; the label chips' two lines and "+n"; the due chip's ellipsis in a narrow card (decided in the CSS).

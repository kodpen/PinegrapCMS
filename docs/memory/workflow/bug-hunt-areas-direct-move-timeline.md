---
name: bug-hunt-areas-direct-move-timeline
description: Bug hunt of the chat talks moved into direct messages and the conversation timeline, 2026-12-08: one fault fixed (a lone separator line), what read clean, what was left
---

## What was read?
- `includes/workspace/direct_move.php` and step 11.0.297 (`upgrade_2026_11_0_ws_direct_chat_move()`), with `tests/workspace_direct_move_test.php`.
- `includes/workspace/conversation_timeline.php` (the read, the card's rows, the poll, approval and request results), `assets/js/workspace_conversation_timeline.js` (runs, layout, zoom, read cache, card, pointer, pinch, the rail's window drag), with `tests/workspace_conversation_timeline_test.php`.
- `channels.php` and `messages.php` read only, for the conversation's own message read (`ws_messages_page()`, ordered by id).

## What was fixed?
- A talk opened and closed with nothing said (only "Conversation closed.") wrote "Earlier talk, moved from the chat." alone into a direct message in use, and made it the channel's last message, on top of the list.
- The separator also took its time from the talk's first line even when that line did not move. Cause: `ws_direct_move_conversation()` tested `$lines`, not the lines that move.
- Fix: `ws_direct_move_messages()` (pure) gives the moving lines first; the separator needs one and takes its time. Test: `test_workspace_direct_move_messages_of_a_talk`.

## What read clean?
- The move's failure path: a failed query throws during an upgrade run (`pg_db_run()` with `install_query_failed()`), so the rollback runs and no chat row is deleted before its lines are written.
- Cursors (`ws_direct_moved_cursor()`), the pick of the team's talks, the plain text (zero-width space before tags and block marks; the renderer's `\s*` does not match it), files kept to the two people, the pause and rerun of the step.
- Moved lines have ids after newer lines but older times. The timeline clamps a negative wait to 0 (`timelineRuns()`, `timelineWait()`); a turn never spans the jump back, as the separator or a new day splits it, so no NaN width.
- Poll ties and leaders, approval counts, request states, the hidden-message total, the 60 s read cache and read tokens, the kept message across reads (`timelineKeep()`).

## What was left, and why?
- The coordinator's brief names "the well at the end of the tabs row": that strip no longer exists (`workspace/workspace-channel-timeline-rail.md`); the rail and Channel info's well were read instead.
- The card names a task made of a message without `ws_can_see_task()`: a task moved out of its channel would still be named there. The conversation's task card was not compared, so it is not called a fault here.
- No sandbox run: the fix changes an upgrade step's rows, not a screen.

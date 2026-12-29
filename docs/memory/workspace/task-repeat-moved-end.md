---
name: task-repeat-moved-end
description: Repeating task with a last day, moved with "This and the following copies" or by its due date in the task window: the last day moves too, so as many copies follow as before (#23186, #23317)
---

## What was wrong?
- "Clean the boxes", every Saturday until 23 January, the copy of the 16th moved to Sunday the 17th with "This and the following copies": the last day stayed the 23rd, the next copy (the 24th) was past it, and the repeat ended at once without a word. Moving the copy back did not bring it back. A longer series lost its last copy (#23186).
- `ws_recurrence_moved_rule()` gave the series' own `end_date` back to `ws_recurrence_save()`.

## What does the last day do now?
- `ws_recurrence_moved_end()` (pure, `includes/workspace/recurrence.php`): days and weeks move the last day by as many days as the copy; months and years count the copies left and take the same one from the new day, as a personal plan does (`workspace-my-calendar-move.md`).
- The way is counted from the day of the rule the copy stands for (`ws_recurrence_base_date()`), not from the Monday it was put off to.
- A series on several weekdays, or whose copy stands off its weekday, keeps its days and so its last day. A series without an end has none after a move.

## Which moves is that?
- The Planning Board and a channel's board and timeline (`ws_task_move`), and the API's `series: following`: all go through `ws_recurrence_moved()`. My calendar does not ask: it moves the one copy, and the rule stays.

## What does a due date changed in the task window do?
- The same (#23317). Before, the window sent the old last day with the new due date: "Watering", every Wednesday until 13 January, put on Thursday the 7th ended at once, and the 6th chosen again did not bring the repeat back.
- The window sends the last day it shows and the server saves that one, so the count is made in the window: `movedEnd()` in `assets/js/workspace_recurrence.js` is the twin of `ws_recurrence_moved_end()`; `followEnd()` runs it from the saved task at each redraw, so the old day chosen again gives the old last day.
- It stays where it is when the person changed "Repeat ends" in that window, chose another rule, or the repeat stands on days ticked by name ("Custom…", every weekday). One ticked day under "Custom…" stays ticked too, while the Planning Board lets it follow the copy.

Tests: `tests/workspace_task_repeat_moved_end_test.php`, `tests/workspace_task_repeat_window_end_test.php`.
Related: docs/memory/workspace/task-repeat-kept-day.md

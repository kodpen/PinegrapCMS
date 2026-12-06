---
name: bug-hunt-areas-workspace-commands
description: Bug hunt of the task commands in a Workspace channel (/task, /assign, /done, /postpone, /timer): five faults fixed in #13590, what was read clean, what was left and why
---

## Which area was hunted?
- A coordinator's hunt of 2026-12-05: the task commands of `includes/workspace/commands.php`, /task (/görev), /assign (/ata), /done (/bitti, /tamam), /postpone (/ertele), /timer (/süre) and their live lines. The commands' server side as a whole was hunted before (`bug-hunt-channel-commands-server.md`). PR #13590.

## What was fixed? (the PR lists each with file and line)
- /done on a task already done posted a second "completed" line in another channel: it answers "T-42 is already done." (`ws_command_done_answer()`).
- /assign named in its line people already on the task, and posted a line when nobody was added (`ws_command_assign_line()`).
- /assign refused a username typed after @ with "Name the people with @.": it reads it as /task does (`ws_command_assign_people()`).
- /postpone refused "next week", "gelecek hafta", "önümüzdeki hafta" (`ws_command_postpone_due()`).
- /timer on the task its timer already runs on answered "Timer started", and its live line "Will start": both say it runs (`ws_command_timer_runs_on()`).
- What each command does now: `workspace/workspace-command-task-actions.md`, `workspace/workspace-command-plan-items.md`.

## What was read clean?
- Rights: /assign and /postpone write through `ws_task_update()` (edit and assign rights), /done through `ws_task_set_status()`, /timer through `ws_task_time_start()` / `_stop()` (`ws_task_time_may_log()`); /task asks `ws_can_assign_to()` and the leave clash before it writes.
- /task's parser probed with day words in any case, apostrophe suffixes, ranges over the new year, "saat 14:00", "1.5 saat", "next week", typed and ambiguous usernames; the preview and the confirm path.

## What was left, and why?
- A day and month already gone by ("3.12" typed on 5 December) is read as next year's by /task and /postpone: the rule of `ws_parse_date_word()`, kept.
- /postpone reads no time after the day and needs the task first; "/timer stop T-42" is not read as a stop: wording choices, not faults.

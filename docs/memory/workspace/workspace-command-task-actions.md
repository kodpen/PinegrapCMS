---
name: workspace-command-task-actions
description: /assign (/ata), /done (/bitti, /tamam) and /postpone (/ertele) in a Workspace channel: how each reads the task and the rest, what it posts, and when it posts nothing (#13590)
---

## How is the task read?
- `ws_command_task_ref()`: a task tag, "T-42", "G-42", "#42" or "42" at the start; the rest of the line follows. The task must be one the writer sees (`ws_can_see_task()`), else "That task could not be found."

## What does /assign read and post?
- `/ata G-42 @ayse <@user:9>`: `ws_command_assign_people()` takes the people picked from the @ list and the usernames typed after @, read as /task reads them (`ws_command_typed_assignees()`: one team member's username, any case, with or without the Turkish letters).
- A typed username nobody has, or several people share, is refused with "Nobody in the team has the username … alone" and nothing is written. Before #13590 a typed @username was refused with "Name the people with @."
- The line "… gave T-42 to …" (`ws_command_assign_line()`) names only the people `ws_task_update()` added; with nobody new nothing is posted and the writer alone reads "Everybody you named is already on T-42." Before #13590 the line named people already on the task.

## What does /done post?
- `ws_command_done_answer()`: a task already done is left as it is and the writer alone reads "T-42 is already done."; a task of another channel or of none gets "… completed T-42" in the channel typed in; a task of this channel gets the line from `ws_task_set_status()` only. Before #13590 /done on a done task of another channel posted a second "completed" line.

## What day does /postpone read?
- `ws_command_postpone_due()`: the first day in the line; "+2d" from the old due date (from today without one, see `workspace-task-zero-dates.md`), any other day word from today, and "next week", "gelecek hafta", "önümüzdeki hafta" as seven days on, as /task reads them (refused with "Say when" before #13590).
- The start moves with the due date (`ws_task_move_dates()`); a time after the day is not read.

## What when somebody on the task is away?
- /assign and /postpone answer with the refusal of `task-handover-away.md`; there is no "anyway" in a command.

## Tests?
- `tests/workspace_command_task_actions_test.php`.

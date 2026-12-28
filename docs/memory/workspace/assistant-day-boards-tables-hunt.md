---
name: assistant-day-boards-tables-hunt
description: Bug hunt (2026-12-28, #22659) of what an assistant proposes about a person's day and a team's boards and tables: seven faults fixed, what read clean, what was left
---

## Which area?
- The change kinds `plan_item`, `own_status`, `own_quiet_hours`, `own_plan`, `board_column`, `board_statuses`, `board_field`, `board_import`, `table_row`, `flow_state` and the note groups, and what an assistant and the API read of a person's day. Files: `ai_ws_kinds.php`, `ai_plan_kinds.php`, `ai_board_kinds.php`, `ai_agenda_kinds.php`, `ai_note_kinds.php`, `ai_module_reads.php`, `record_ai.php`, `report_ai.php`, `api_day.php`, `api_commands.php`, `api_meeting_link.php`.

## What was fixed? (#22659)
- Table rows (`assistant-table-row-cells.md`): an empty cell could not be filled, a record link could not be set and stopped every other change of its row; a change of one cell sent the whole row; the later of two columns of one name won in silence; a value as it was read, or a number written 1.234,56, was refused without naming the column; the card and the decision showed the row as one cut line.
- Plan items: a time beside a whole-day item was dropped in silence, and the 09:00 an item without a time gets was not on its card (`assistant-plan-items-for-people.md`).
- Own status: `until` with an offset was taken as wall-clock time, and `end` or a note that would not be set stood on the card (`assistant-plan-writes.md`).
- My day over the API and to the assistant counted due and overdue tasks by the site's day (`ws-api-day-hunt.md`).

## What read clean?
- `plan_item` days and times are the site's clock and the assistant is told so. A plan item over midnight, an end before its start, a status whose end has passed are refused or right.
- Quiet hours: over midnight, `off` clears the days off too, as the screen does.
- Board columns, task fields and imports: the last column, the one that means done, a removed option that tasks use, an import's bad lines are said on the card or refused by the screens' own checks.
- `flow_state`, the note groups, the meeting link, the slash commands and the reports.

## What was left?
- A new board column, task field or table row shows no Undo on its card though its kind can be made undone: nothing wrong is said, not changed.
- A log line of a board's change says "on Claude's proposal" whichever assistant proposed it.

Related: assistant-table-row-cells.md, pinegrap-ai-workspace-writes-more.md

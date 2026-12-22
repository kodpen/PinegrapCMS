---
name: planning-board-calendar-hunt
description: Bug hunt of the Planning Board and Work Calendar screens (2026-12-21, #17453): eight faults fixed (arrows, private task titles, a dragged task's days), what read clean, what was left
---

## Which area was it?
- `workspace_board.php` and `workspace_calendar.php`: `startBoard()` and `startCalendar()` in `assets/js/workspace.js`, `workspace_calendar_cells.js`, `includes/workspace/calendar.php`, `ws_board()` and `ws_conflicts()` in `schedule.php`.
- Tests: `tests/workspace_work_calendar_month_test.php` (`ws_calendar()` whole, over fixed rows), `tests/workspace_planning_board_moves_test.php`, `tests/workspace_workload_plan_test.php`.

## What did it fix?
- Work Calendar's month arrows went from the last task's first day (`$first` written over in the loop), so "Next month" could stay on the same month.
- The board and Clashes named tasks of private channels to a board holder or lead who is not in them. How is one shown now? It keeps its share of the day and reads "A task you cannot see" (`ws_plan_grid_told()`, `unseen`); nothing opens or moves it. `GET /workspace/plan` still gives its id and minutes.
- A task over several days got the day it was dropped on as its due date, even on its own cell. It now moves by the days carried (`dueCarried()`); a drop on its own cell saves nothing.
- With a person picked on the Work Calendar, the people beside the grid were counted by the tasks they share with that person. They keep their own figures; only the grid and "The month in figures" are narrowed.
- The menu of a cell's "+" was cut at the board's edge on the last row; it is the floating `ctxMenu()`.
- "Open the week on the board" opened this week; it sends `?from=` of the day. The board's "Filter" has the person of `?person=`, so it can be cleared (`ws_board_people()`).
- Clashes weighed agent channels' tasks, which the board leaves out; its last day was read in UTC.
- Messages were read by the hour, so in a half-hour zone (India) the last half hour counted on the next day; read by the quarter now.

## What read clean?
- Tasks in the bin, done, without a date, over the month's edge; months starting on any weekday; a holiday, leave and a weekend's work; a person with no task; the longest name; "+N more" and its card; 1,440 and 390 px, light and dark.

## Which period do the arrows count from while an answer is awaited?
- The one asked for (`state.from`, `state.month`), so two quick presses go two periods on. `load()` of both screens keeps a serial (`loadSerial`) and draws only the answer to the latest question; a filter, "Today" or a saved change asks for the period stepped to.
- A failed latest answer puts the period back to the one on the screen and is told; an older one that fails says nothing. The board then counts Clashes again.
- "This month" is sent as an empty month: an arrow pressed before its answer counts from the month the server last named, else the reader's clock.
- Symptom (#17459): "Next month" pressed twice went one month on; a late week was drawn over the newer one. Test: `tests/workspace_board_calendar_steps_test.php` runs both screens in Node.

## What was left?
- A cancelled task still counts in a person's "tasks" and hours of the month, and a day with 100 tasks makes a row 2,400 px tall: behaviour choices, not faults.
- A very long name squeezes the avatar beside it a few pixels (`backend.src.css`, held by other work that day).

Related: docs/memory/workspace/workload-plan-hunt.md, docs/memory/workspace/plan-board-grid.md, docs/memory/workspace/workspace-calendar-cells.md

---
name: planning-board-later-days
description: The hour of a plan item over several days on the Planning Board: on its first day only, empty (not "00:00") on the later days, in the cell, the Team widget and GET /workspace/plan
---

## What does a board cell say about a plan item over several days?
- Its hour (`time`, HH:MM) stands on the item's first day only. On the later days, the last one included, `time` is '' and the cell shows the title alone; `minutes` still counts what falls on that day.
- An item that begins at 00:00 keeps "00:00" on its first day. A whole-day item has no hour.
- An item that ends exactly at midnight is not on the next day.

## Where is it decided?
- In `ws_plan_grid()` (`includes/workspace/schedule.php`), by the `continues` of `ws_calendar_event_days()` (`calendar.php`), the function the Work Calendar and My calendar use.
- Every reader writes `time` as it comes: the board's cells in `workspace.js`, the dashboard's Team widget ("Visit: … · 14:00") and `GET /workspace/plan`. None needs a rule of its own.
- The calendars keep `time` as the day's midnight beside `continues`, because My calendar's week places the item by it; the board places nothing by the hour, so it sends none.

## In which order do the items of a cell stand?
- By their start (`ws_events_between()`), so an item begun on an earlier day stands above the day's own.
- The foot of a cell (`.ws-board-cell`, 2rem) holds the load bar and its figure; with 1.4rem the figure stood on the last item of a day with three or more.

Symptom it fixed: "00:00 Fair" on the second and third day of a visit begun at 14:00. Test: `tests/workspace_board_later_days_test.php`.

Related: docs/memory/workspace/planning-board-calendar-hunt.md, docs/memory/workspace/plan-board-grid.md

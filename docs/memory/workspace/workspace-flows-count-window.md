---
name: workspace-flows-count-window
description: What a flow's counts "since the last run" (New orders, New form submissions) are counted between, in a Condition, a text and a report; first run, event start, failed run, pause, Try (#21114)
---

## Which counts?
- Those of `ws_scheduled_metrics()` with `since` (`orders_new`, `forms_new`). A Condition box, `{{count:…}}` in a text and a report's counts read the same window: `ws_step_action_row()` names the run (`count_of`), `ws_scheduled_count_bounds()` asks `ws_flow_count_window()` (`flow_records.php`) only when such a count is read.
- Symptom (#21114): they counted the last 24 hours, so an hourly flow told one order all day and a weekly one missed six days.

## What is the window?
- From the start of the last run that counted to this run's own start. Which run counts is the rule of the records box (`workspace-flows-records-edge.md`): done or open; a run that failed, was cancelled or was skipped leaves its records to the next, also when it had told them before it failed.
- First run ever: from the publication of its version. After a pause: from the last run that counted. A late run: nothing is lost.
- The second a run starts in belongs to the next run. For a flow an event starts it belongs to the run itself, or the order that started it would be told one run late.
- A run with no anchor (by hand, a web address, another flow) opens at the flow's own last run. Those runs are cleared after 30 days (`WS_FLOW_RUNS_KEEP`): with none left the window opens 30 days back at most.
- A converted action's first run as a flow goes on from its last run as an action.

## What does Try count?
- Without a run and in the trial of the whole flow: from the last run that counted to now. With a run chosen: that run's own window. A flow never published: the last day.
- A text tried without a run still shows `{{count:…}}` as written.

## Tests?
- `tests/workspace_flow_count_window_test.php` (the product's queries on an in-memory database); hourly, daily, weekly, failed, paused and event flows run on a sandbox (2026-12-25).

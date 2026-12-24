---
name: workspace-command-task-date-range
description: How /task reads a range written as one word ("15.12-18.12"): a range already begun stays this year, one gone by is next year's, one across the new year runs into January
---

## How does /task read a range written as one word?
- `ws_command_parse_task()` reads `25.09-27.09` (dots or slashes, an optional year on either side) as `start_date` and `due_date`; two days without a year are read together by `ws_parse_date_pair()` ([[workspace-command-leap-day]]), a side with a year by `ws_parse_date_word()`.
- A range that has already begun keeps its first day this year: `15.12-18.12` typed on 16 December is 15–18 December 2026. When only the last day has a year and the first would fall past it, the first day becomes the latest one with that day and month on or before the last (the last day's year, else the year before).
- A range wholly gone by is next year's (`1.12-5.12` on the 16th: 1–5 December 2027); one across the new year runs into January (`28.12-3.1`, `10.12-3.1`); a first day typed with its year is kept as typed.
- One day may also be written year first (`2027-01-08`, #19387); a range of two such days is read with slashes or dots (`2027/01/08-2027/01/10`), not with dashes.
- A slash follows the site's order; when one side fits only the other order, both are read in it (`30/12-2/1` on a month-first site), docs/memory/core/typed-date-reader.md.

## What did it do before?
- Before the fix, `15.12-18.12` typed on the 16th gave a task from 18 December 2026 due 15 December 2027: the first day was moved a year on and the two days were sorted.

## Where are the tests?
- `tests/workspace_commands_test.php`, `test_workspace_command_parse_task_reads_a_range_already_begun`.

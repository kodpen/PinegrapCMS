---
name: workspace-command-leap-day
description: How the Workspace commands read a day without a year: the first year from this one on that has it (29.2 is the next 29 February), and how a range or /away keeps its two days together (#17951)
---

## Which year does a day typed without one get?
- `ws_parse_date_word_lower()` takes the first year from this one on in which the day exists and has not gone by: `29.2` on 31 December 2027 is 29 February 2028, on 1 March 2028 it is 29 February 2032, on 1 March 2096 it is 29 February 2104 (2100 has none).
- A typed year is never changed (`29.2.2027` stays unread), and a day no year has (`30.2`, `31.4`) stays unread and in the title.
- Read forms: `29.2`, `29/2` (`2/29` too, docs/memory/core/typed-date-reader.md), `29.02`, with a suffix after an apostrophe (`29.2'ye`). A month's name ("29 February") is not read by any command.

## How are the two days of a range kept together?
- `ws_parse_date_pair()` reads two days without a year as one range: the first year that has both, the last day in the same year or, across the new year, the next. Read one by one, `27.2-29.2` typed in January 2027 would be a year long; it is 27–29 February 2028.
- `/task` and `/away` with one word (`27.2-29.2`) count a range already begun; `/away 27.2 29.2` in two words never begins before today.
- `/task` with two separate day words reads each from today on its own and sorts them, so `27.2 29.2` there is not kept together.

## What did it do before?
- `29.2` was looked for in the current year only: nothing was read in a year without it, and once gone by it became `2029-02-29`, a date that does not exist.

## Where are the tests?
- `tests/workspace_commands_test.php`: `test_workspace_command_leap_day_without_a_year`, `test_workspace_command_leap_day_in_a_range`.

Related: docs/memory/workspace/workspace-command-task-date-range.md

---
name: personal-plan-repeat-hunt
description: Bug hunt of repeating plans on My calendar (2026-12-19): skipped times came back after a series moved; what read clean
---

## What was fixed?
- A series moved to another first day (drag or "Move to…" with "This and the following" on its first time, or the drawer's start day changed) kept its skipped days on the old dates: a time deleted or changed alone came back, the changed one drawn twice.
- The same on "This and the following" from a later time moved to another day: the days handed to the new series were the old dates.
- Now `ws_personal_plan_skips_carried()` (pure) carries each skipped day to the same time of the moved series (the k-th time stays the k-th, counted from the cut); the save and `ws_personal_plan_series_cut()` write them, and the new series' reminder is set again.
- A rule changed to another frequency or step keeps the days as they were (not decided otherwise).

## What read clean?
- 31st of a month and 29 February (last day of the short month, back on the day after), every N.
- "Until" inclusive of its day; "After a number of times" gives exactly N, also for all-day and overnight (23:30-00:30) plans; the drawer reads both back.
- Weekly and daily times across clock changes in America/New_York, Australia/Lord_Howe (half hour) and Europe/Istanbul (none): same wall-clock hours, no time twice in a day view.
- "This one" on the first time; "This and the following" on the first time is the whole series.
- A daily series ten years old in a month view: the first time is reached by arithmetic, about 0.2 ms.
- Skipped days are the series' own, so every reader it is shared with sees the same times.

## What was left?
- A time changed alone to a day before a later cut stays with the old series when "This and the following" deletes the rest (its first day is not recorded).

Related: docs/memory/workspace/workspace-personal-plan-repeat.md, docs/memory/workspace/workspace-personal-plan-repeat-edges.md

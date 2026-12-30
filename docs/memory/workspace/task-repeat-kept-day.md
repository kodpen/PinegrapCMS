---
name: task-repeat-kept-day
description: Repeating task on the 29th, 30th or 31st: a new end date or "every N" set while the newest copy is on a short month's last day keeps the day of the month (#22544)
---

## What was wrong?
- "Every month on day 31", newest copy on 28 February, a new "Ends" date: the repeat became "Every month on day 28" and the later copies moved to the 28th; the same from 30 April, for a yearly repeat on 29 February, in the drawer, the API and the assistant's change of a repeat (#22544).
- `ws_recurrence_save()` counts a changed rule from the newest copy's day, which a short month may have cut, and wrote that day over `anchor_date`.

## Where is the day of the month kept?
- In `anchor_date` of `ws_task_recurrences`: no column of its own. It is the day the rule counts from, not a promise that a copy was due on it.
- `ws_recurrence_kept_anchor()` (pure) gives the date a changed rule counts from: the nearest earlier month, by the new rule's own steps, that has the full day (31 January for a copy of 28 February; 31 December for every 2 months). Where no month within 12 steps has it, the longest day found.
- `occurrences` is the place of the next copy counted from `anchor_date`, so it is 2 or more after such a save. It is not the number of copies made.

## When is the copy's own day taken instead?
- When its due date was changed in the same save: the day chosen is the new day.
- When the copy is not a date of the series, is not on its month's last day, or the anchor's day is no later than the copy's: a rule that is on the 28th stays on the 28th.
- When the frequency changes (monthly to yearly), and when a stopped repeat is set again: a new rule, counted from the copy.
- A series changed before this fix has lost its day; nothing brings it back but setting the due date.

## Who else counts the same way?
- The drawer says the rule and its next dates before the save: `keptAnchor()` in `assets/js/workspace_recurrence.js` is the twin, reading `anchor_date` from `ws_recurrence_shape()`.
- My calendar's plans keep the day in a column, `ws_personal_plans.repeat_day`: `personal-plan-month-end-cut.md`.

Tests: `tests/workspace_task_repeat_kept_day_test.php`.

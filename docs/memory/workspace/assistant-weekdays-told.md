---
name: assistant-weekdays-told
description: The day of the week beside each date Pinegrap AI reads of events, bookings, plan items and tasks (ai_times.php), so that the model does not work it out; what applications keep, how a new kind is added
---

## Why is the day of the week told beside a date?
- A model given `2027-01-04` alone works the day out itself: four of seven Turkish answers about the week after the year's end named a day one early (#22518). The dates and the times were right, and no task's day was wrong, whose `about` had the day already.

## Where does it stand?
- In a sentence: `2027-01-04 (Monday)`, English and in full, as the sentence around it (`pg_calendar_event_day_named()`): `on_range` and `repeats` of an event, `recurrence.summary` in `read_module` (`ws_ai_days_named()`).
- In `about` of `search_records` and `read_record` for a calendar event and a plan item, and for a booking found among all kinds: `Mon 04.01.2027 18:00`, the site's own form in the reader's language (`ws_day_label()`), as a task has it. `ws_refs_resolve()` gives it as `about` beside `meta`; `ws_ai_ref_about()` picks it. What people see (`meta`, cards, pickers) is unchanged.
- Beside a field: `start_weekday`, `day_weekday`, `due_date_weekday`, `worked_on_weekday` (time entries) and the like, by `ws_ai_days_beside()`: `read_task`, a booking in `search_records` and `read_record` (`ws_ai_agenda_rows()`), and the kinds of `ws_ai_days_kinds()` in `read_module`. The date itself stays as it was, since the model sends it back to a tool. An end has its day only when it is another one than the start's.

## Who does not get it?
- An application over the Site API or MCP, Claude too: their contract. `ws_ai_days_asked()` is false while `ws_ai_tool_caller()` is set, and the record read of an agent request (`/workspace/agent-requests/{id}/records/{type}/{record_id}`) asks `ws_ai_record_present()` with its scopes. `on_range` has the day for them too.

## What still has no day?
- `details` and `fields` of a record: the stored value; `about` beside them has the day.
- The dates of free text and of what is drafted ("tomorrow" in a flow): the line of the moment names today's day alone. It is told with every request, so no longer line was added.

## How is a new kind added?
- A kind of `read_module` whose rows say when something takes place: its name in `ws_ai_days_kinds()`; a field with another name: in `ws_ai_days_beside()`. The free times of one day and a room's day name the day once, at the top.
- Tests: `tests/workspace_ai_weekdays_test.php`.

Related: docs/memory/workspace/assistant-times-told.md, docs/memory/workspace/workspace-event-repeat-told.md

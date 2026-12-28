---
name: ws-api-day-hunt
description: Bug hunt of the Workspace API's plan items, search and owner's day (includes/workspace/api_day.php, #13599): three faults fixed, what read clean
---

## Which area?
- `includes/workspace/api_day.php`: `workspace.plan_items.*` (written through `ws_event_save()` in `schedule.php`), `workspace.search` over `ws_palette_search()` and `workspace.my_day.get`. Tests: `tests/workspace_api_day_test.php`, `tests/workspace_visit_contact_test.php`.

## What was fixed? (#13599)
- A dry run of a plan item change that left `contact_id` out echoed the visit's kept customer id, also to a key without `customers:read` that GET shows as hidden. Now `ws_api_plan_item_would()` echoes a sent id, and a kept one only where the key may name it, else `null`.
- A timed item whose end time came before its start on one day was refused with 422 on `end_date`, which no end date could mend. `ws_api_plan_item_refused_field()` now names `end_time` then.
- `due` of `GET /workspace/my-day` asked `ws_tasks_list()` for tasks due up to today, 50 at most: undated tasks stored as `0000-00-00` sort first and could take every place. `ws_api_my_day_due_filters()` sets the first day `0001-01-01`.

## Whose day is it for tasks? (#22659)
- `tasks_overdue`, `tasks_due_today` and the tasks of `due` go by the day of the person asked for, in their own zone (`ws_task_day_in_zone()`), as My Tasks does; `tasks_date` names that day. `date` and `plan_items` stay the site's day, as the calendar does.
- Before, a person ahead of the site's zone was told of no task due today for hours after their midnight, and one behind it read today's task as overdue.

## What read clean?
- Search: the scope narrowing (tasks with `tasks:read`, each record kind with its scope, an empty kind list finds no record), `/` refused, Claude's channel filter, whole addresses. Direct messages never reach a key: `ws_direct_can_read()` refuses every application.
- Plan items: who may write (`ws_event_save_check()` before the dry run), a moved item keeping its length in days, a kept customer and meeting link, 404 and 403.
- My-day: the counts already leave `0000-00-00` out; approvals, read receipts and agent questions always carry a channel.

## What was left?
- `Today` (`ws_home()`) reads due tasks the same way with 200 places: outside this area, not changed.
- `GET /workspace/plan-items/{id}` opens a calendar holiday that was left out (`skipped`), which the list and the day leave out: no flag says so; left as it is.

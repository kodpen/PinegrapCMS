---
name: home-care-visits-hunt
description: Bug hunt of a home care firm's rota (2026-12-29, #23181): repeating visits as tasks with an hour, the planner's two screens, the carer's phone without signal; what was fixed, read clean and left
---

## Which story is walked?
- Nine carers, one planner, old people visited at home, on a sandbox in the zone Europe/Berlin: visits that repeat (every weekday 08:00, Tuesday and Friday 18:00, every second Saturday) as repeating tasks, single visits as plan items, leave, a visit overnight, the night the clock changes, and the carer's phone at 390 px. Money, erasure and the carer who leaves were walked before (`core/home-care-firm-hunt.md`).

## What was fixed (#23181)?
- My calendar: a coming copy of a repeating task had no hour, so a carer read "8:00" on Monday and nothing on the days after, while the calendar feed told it. `ws_my_calendar_copy_item()` keeps the due time.
- My calendar's List, month cell and the phone's day: every visit stood before every task, so 08:00 came under 14:00. `dayLines()` lays them by time (`workspace-my-calendar.md`).
- Work Calendar and Planning Board: a visit had its hour, a task did not, so the planner saw no rota. Both now write the due hour before the title on the due day (`ws_task_due_hour()`), also in the "+N more" card; a task the reader may not see keeps its hour to itself (`ws_plan_tasks_told()`).
- Planning Board: a coming copy cut by its cell did not say its title in the tooltip.

## What read clean?
- A visit 22:00 to 06:00 stands on both days; 01:30 to 03:30 over the change to summer time keeps its clock hours; visits that overlap share the day's width; leave shows over the visits and as "Away" on the board.
- A repeat on a day off is asked about when made, and its copy moves to the next working day.
- The phone without signal: a tick, "Start work" and a changed title each say that the site did not answer, nothing looks done that is not, and typed words stay.

## What was left?
- Work Calendar cells keep plan items before tasks; only My calendar mixes them by time.
- Nothing warns of two visits of one carer that overlap, and none of travel between two houses.
- The carer a visit is given to, or whose visit is moved, is not told; the visit opens as a form that cannot be changed, its note last.
- Nothing typed offline is sent by itself when the signal is back.
- When a client dies: staff cancel each coming booking, and the customer is always told of a cancellation ahead (moving one has "Tell the customer", cancelling has not). A booking not cancelled still sends its reminder to a disabled account, as news of an order does (`erp/funeral-home-hunt.md`).
- One person's hours are not split between two payers by themselves: two invoices are written by hand.

## What was not walked?
- The enquiry, the quote and its acceptance in a browser, a photo on a task, the family's guest page and its removal, mileage, profit by client: read only in the memory of earlier hunts (`customer-guest-project-hunt.md`, `law-office-hours-hunt.md`).

Tests: `tests/workspace_my_calendar_day_order_test.php`, `tests/workspace_plan_due_hour_test.php`.

Related: docs/memory/core/home-care-firm-hunt.md, docs/memory/workspace/workspace-my-calendar-week.md, docs/memory/workspace/planning-board-calendar-hunt.md

---
name: working-calendar-person-leave
description: One person's leave given in Site Settings (Working calendar, "Give leave"), on the board's plus button and in the Work Calendar: what is written, who is offered, what the list shows
---

## Where is one person given a day of leave?
- Site Settings, Team and working hours: Working calendar, "Add a holiday or a leave", or "Give leave" on the person's row in Team members (the same drawer, that person chosen).
- Planning Board: "Mark the day as leave" in the right-click menu of a person's day and in the menu of its plus button.
- Work Calendar, a day's menu: "Mark the day as leave: <name>" while the calendar is narrowed to a person, else "Mark the day as my leave", which writes the one looking (before, it wrote nobody's).
- PR #23765. The symptom: "Who it is for" offered the company and the departments only.

## What is written?
- The record of "Mark the day as leave": kind `leave`, scope `people`, one row in `ws_event_people`, through `ws_event_save()`. `ws_holiday_add()` writes it when `person_id` is given; never yearly.
- The name is optional for a person; left empty the title is "Leave". The first day is not.
- `workspace.js`: `markLeave()` is the one writer of the board's two menus and of the Work Calendar.

## Who is offered?
- `ws_leave_people($viewer)`: the team members `ws_assignable_ids()` allows, the rule `ws_can_assign_to()` and so `ws_event_save_check()` ask. "Give leave" is drawn for the same people.
- `ws_leave_person_refused()` refuses before anything is stored: somebody not in the team, somebody the viewer may not plan for. The field's value is `person-<id>`; a broken one is refused and never read as 0, the whole company.

## What does the list show of a leave?
- The person's name, the days, the pill "Leave" and Remove; ahead, and ended within the last month (`ws_leaves_kept()`).
- Never the title: it may be a reason the person wrote. It is not read from the table, and the message and the log name the person alone.
- Only leaves naming somebody on the viewer's board (`ws_board_scope()`). Its other people are counted, never named ("Deniz and 1 other"): on the row, the Remove label, the message and the log, as Remove takes the whole leave off.
- Order (`ws_holidays_order()`): what is ahead, then yearly holidays, then what is over, so a new leave is not under "Show all".

## Why does the chosen person survive the autofill guard?
- "Give leave" sets the select by script in the click itself, within the time a trusted press on a button covers ([[settings-modal-autofill-restore]]). A script that picks with no press before it is put back: drive the field with keys or a mouse in a browser check.

Tests: `tests/working_calendar_person_leave_test.php`. Related: [[workspace-holiday-settings]], [[leave-bookings-other-ways]].

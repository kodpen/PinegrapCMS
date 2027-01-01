---
name: agent-guide-foot-hunt
description: Bug hunt (2026-12-31, #23848) of the AI agent guide's doors in the panel and on a site page, and of a person's leave given from the Working calendar: what was fixed, what read clean, what was left
---

## What was fixed?
- The guide named recipes that answered "Guide topic" 404: `start` named every designer, content, store and Workspace recipe to a manager, a user with one folder and a forms manager; "Easy to miss", the forms topic and `workspace/fill-screen` did the same. A line that leads to another topic carries `topic` and is left out for a reader it is not listed to (`api/agent-guide-engine.md`).
- Site Settings, Team and working hours: the Working calendar's row said "No day off entered" over a list that held a leave or a yearly holiday starting next year. It says "No day off this year · 1 leave" (`settings-team.md`).

## What read clean in the guide?
- Walked signed in as administrator, designer, manager, a user with one folder, a Workspace member, a forms manager and a user with no right: the foot's two links, the button box's icon, `llms.txt`, a 304, every topic listed, every screen the panel topic names.
- A user with no right lands on their account page, with no foot and no button box; `?edit=no` has no icon.
- The File Manager's line with a second site language on: for whoever may edit a file; "How it is done" only where the recipe opens; no line on a site of one language.

## What read clean in a person's leave?
- 31 December to 6 January over a yearly holiday, a weekend and two bookings: the bookings' number is said, the bookings stand, the free times of all those days are gone; a second leave over the first, a changed one and a removed one give back only their own days (measured with `pg_booking_agenda_free_slots()`).
- Planning Board, Work Calendar and My calendar of both people; the inbox lines entered and removed; a lead with no other right marks a day for a member of the department.
- The drawer refused with no first day: it stays open with the person, the hint and no "Every year".

## What was left?
- A leave is whole days: no half day is offered anywhere. A meeting or another plan item with hours takes part of a day.
- The same days given twice to one person are two leaves, and removing one leaves the person away.
- The Bookings agenda does not mark a day its staff member is on leave.
- Not walked: a holiday read from an address. The picker's line on a real upload and a private label read right (`workspace/untried-december-hunt.md`).

Tests: `tests/agent_guide_test.php`, `tests/easy_to_miss_test.php`, `tests/settings_team_fold_test.php`. Related: docs/memory/api/agent-guide-panel-foot.md, docs/memory/workspace/working-calendar-person-leave.md

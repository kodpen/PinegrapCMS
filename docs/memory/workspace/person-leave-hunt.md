---
name: person-leave-hunt
description: Bug hunt of one person's leave (2027-01-01, #24035), from who gives it to who feels it: five faults fixed, what was tried and clean, what was left
---

## Which story was walked?
- A manager, a department head who may plan for some people only and the person themselves, on a sandbox: a leave given in Site Settings, on the Planning Board and in the Work Calendar, corrected, made shorter and removed, and what each reader says of the same days. The site in Istanbul, the person in Los Angeles.

## What was fixed in #24035?
- A leave for somebody switched off or taken out of the team meanwhile (a board still open, `people` of the API or of an assistant's card) was written for whoever gave it. `ws_event_save_check()` refuses: "That person is not in the team." With others named beside them they are left out, as before; an item that names them already stays theirs.
- On a phone the calendar of First day and Last day hid Sunday, in "Add a holiday or a leave" and in the plan item form (`ui/pg-datepicker-drawer.md`).
- The unread line "… changed your leave" stayed, and counted, after the person removed that leave, their own, themselves.
- A leave changed twice before the line was read: "(was …)" named days the reader had never seen (`ws_leave_days_known()`).
- An assistant read that only the maker, a settings holder or a department's lead may change a plan item, so it denied the person and their lead their right over a leave (`leave-corrected-and-told.md`).

## What was tried and clean?
- A leave over a weekend and a yearly holiday: the board says Holiday on that day and Away on the others, the load is spread past both, work due on a day of it is a clash; shortened or removed, every reader follows at once.
- The booking widget's free days, the notice of bookings already made (who gets it, its number after a correction), the .ics feed, the person card, My calendar, Today, who is on leave today, the quiet hours up to the end of a leave.
- Two leaves that overlap; a leave for a day past, also more than a month ago (told, not in the card's list); one of somebody switched off later: still listed, corrected and removed.
- A leave of several people: a head who leads one of them may neither change nor remove it, and the card counts the others.
- Refusals in the settings drawer keep the chosen person; a double press on "Mark the day as leave" writes one leave.

## What does not exist, so cannot fail?
- No event starts a flow on a leave, a working day of a flow or of a repeating task is the company's (`workdays.php`), and a leave never switches "I am away" on: a stand-in follows that alone.

## What was left?
- The same leave given twice stands twice, and removing one says the leave is gone: #24046, needs a decision.
- The Site API answers a leave for somebody gone with 403, not 422 on `people`, and its route text does not say that the person and their lead may correct a leave: both files were held by open PRs.

Test: `tests/workspace_person_leave_hunt_test.php`.

Related: docs/memory/workspace/working-calendar-person-leave.md, docs/memory/workspace/leave-corrected-and-told.md, docs/memory/workspace/colleague-away-hunt.md

---
name: employee-leaves-hunt
description: Bug hunt of an office whose employee leaves on Friday and whose successor starts on Monday (2026-12-25): tasks, plan, timer, campaigns, orders; what was fixed, read clean and left
module: user_left_behind
---

## What was the area?
- One story: an office of six with a store, the ERP, forms and the Workspace. One of them leaves: the week before, the last day (account switched off or deleted), the night's jobs, the successor's Monday, a month later.

## What was wrong and is fixed? (PR #20610)
- A task that still names somebody who left (switched off, out of the team, deleted) could not be saved with its people: "Tasks can only be given to members of the team.", and no list showed the person to take off. They stay on it until a save takes them off (`ws_people_asked()`, people.php); nobody who left is put on anything new.
- A plan item (leave, visit, meeting) that names only somebody who left passed to whoever saved it, also when only its title was changed over the API or by an assistant. It stays theirs, and a disabled person keeps their place in a meeting for their return.
- The people pickers of a task and a plan item draw such a person first, marked "Not in the team" (`peopleWithLeft()`, workspace.js; `ws_people_left()`).
- A task timer left running went on for ever: only its owner can stop one, and staff could only delete it, the worked time with it. It stops as the account closes (`ws_gone_timer_stop()`, gone_work.php); one past a working day is kept as not billable (`task-timer-forgotten.md`).
- The questions before an account is deleted or disabled did not name its scheduled campaigns, which are put on hold at their hour (`core/email-campaign-scheduler-right.md`): `campaigns` of `pg_user_left_behind()`, e-mail and SMS.
- View Order left out "Sold by" and who cancelled once the account was deleted: "#75 (deleted)" (`pg_user_picker_label()`).

## What read clean?
- Tried: channels and their owner, approvals, a repeating task whose setter and people are gone (it ends with a line in its channel), the settings' departments, the clashes, an open panel session after a switch-off and after a deletion.
- Tried: 120 lists and 11 detail screens before and after the author of every sample record was deleted: no list loses a row, the name alone goes ("[Unknown]" where a sentence names it; a submitted form says "Deleted user #<id>").
- A table of the person's own, shared with others: open while the account is disabled, closed to everybody once it is deleted; the deletion asks who gets each (`data-tables-of-deleted-account.md`).
- Only read: delivery problems, content review, survey follow-ups, applications, privacy requests, reminders, mail holders: none waits for somebody who is gone.

## What was left?
- Open tasks and customer visits go to one colleague in one press (`core/user-hand-over.md`); bookings are given one by one. What hangs on a person is listed: `core/user-held-records.md`.

## What was not walked?
- A live mailbox, connected calendars and assistants, a flow run in the night (`flows-a-year-hunt.md`), bookings (`commerce/booking-staff-leaves-hunt.md`), affiliate commissions, a blog article's public page.

Tests: `tests/employee_leaves_hunt_test.php`.

Related: docs/memory/workspace/gone-person-work.md, docs/memory/core/user-delete-question.md, docs/memory/workspace/workspace-people-picker.md

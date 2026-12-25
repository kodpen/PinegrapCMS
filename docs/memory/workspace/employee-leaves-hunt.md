---
name: employee-leaves-hunt
description: Bug hunt of an office whose employee leaves on Friday and whose successor starts on Monday (2026-12-25): tasks, plan, mail, flows, approvals, bookings, reports; what was fixed, read clean and left
---

## What was the area?
- One story: an office of six with a store, the ERP, forms, bookings, a support mailbox and the Workspace. One of them leaves: the week before, the last day (account switched off or deleted), the night's jobs, the successor's Monday, a month later, and the return in summer.

## What was wrong and is fixed?
- A task that still names somebody who left (switched off, out of the team, deleted) could not be saved from its form: "Tasks can only be given to members of the team." Now they stay on it until a save takes them off (`ws_people_asked()`); nobody who left is put on a new one.
- A plan item (leave, visit, meeting) that names only somebody who left passed to whoever saved it, also with a changed title over the API. Now it stays theirs.
- The people picker draws such a person, marked "Not in the team", so they can be seen and taken off.

Tests: `tests/employee_leaves_hunt_test.php`.

Related: docs/memory/workspace/gone-person-work.md, docs/memory/core/user-delete-question.md

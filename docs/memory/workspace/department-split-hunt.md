---
name: department-split-hunt
description: Hunt of a department split in two and archived (#19051): what follows its people, tasks, repeats, channels, mail and days off, the faults fixed, what was left
---

## What was walked?
- On a sandbox: "Sales and support" (ten people, a lead, a deputy, one on leave) with its channels, tasks, two repeats, a department meeting, a day off, a mailbox room and a mailbox in a channel. Twice: the old department kept and renamed "Sales" beside a new "Support"; and two new ones made and the old one archived as it stood.
- A department is never deleted, only archived. A rename changes nothing else: everything goes by its id.

## What was fixed?
- A task of an archived department lost it at any save of its page, a new title included: the form's select lists the departments in use, and every save sends the form whole. `keepDepartment()` (`workspace_task_read.js`) puts the task's own in.
- Channel settings took an archived department off the channel at Save, and the plan item form could not be saved without another one (#19055): `departmentOptions()` (`workspace.js`) adds the stored one, marked "(archived)". `ws_event_get` names an item's department (`ws_event_department_of()`): an archived one only to whoever may change the item, anybody else reads "Department (archived)" (#19788).
- Whoever was taken out of their own department, or whose own went to the archive, had none in use marked as their own. After a save and an archive they get the first in use they are in (`ws_settings_own_departments_settle()`, pure `ws_settings_own_department_pick()`); a choice in use is never changed.
- A repeat set by a former lead gave copies with nobody on them: `platform/workspace-recurring-job-hunt.md`.
- A template's or a flow's task for an archived department came with nobody and no word of it; now it counts as "nobody on it: …" (`ws_template_pool()`). "The lead of the department" is the first lead who is on the team (`ws_template_lead_pick()`): with two, a first one who had left hid the other.
- The Working calendar named an archived department's day off "Department": `workspace-holiday-settings.md`.
- An archived department gives its lead no rights over people. Its readers are listed in `tests/workspace_lead_departments_readers_test.php`.

## What read clean?
- The department's own tasks, filters and counts after the split; the Planning Board and the workload of each new lead; leave, which is the person's; a department's meeting, asked of whoever is in it now; the mailbox room, which follows the department's people; a mention, which shows the department's name of today; the person card, which names no archived department.
- An approval names people, never "the lead"; tables, notes and saved replies are shared with people and channels, never a department.

## What was left?
- An answer to a mail conversation in an archived channel stops the reading of its mailbox (`mail.php` was held): #19054.
- The API's task lists leave out the archived department's own tasks for its lead, though each can be read by id: `ws_api_task_seen_sql()` in a held file.
- The API takes a new task for an archived department, which no form offers.
- An archived department's yearly day off goes on for whoever is still ticked in it, until the day is removed.
- Not tried: a real mail server, a flow run through its canvas, Pinegrap AI's answers.

Tests: `tests/workspace_department_split_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-team-settings.md, docs/memory/workspace/mail-room.md

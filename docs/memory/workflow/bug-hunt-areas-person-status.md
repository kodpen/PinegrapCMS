---
name: bug-hunt-areas-person-status
description: Bug hunt of a person's own status (PS1 to PS4: person_status.php, api_person_status.php, /mystatus, the People block, the agent question's away line), PR #14361: what it fixed and what read clean
---

## What was hunted?
- `includes/fn/person_status.php`, `includes/workspace/api_person_status.php`, `person_status_command.php`, `person_status_brief.php`, `person_status_screen.php`, the save in `people.php` and the status parts of `workspace.js`, PR #14361. The area's line: `bug-hunt-areas-10.md`.

## What was fixed?
- `/durumum dışarıda 18:00’e kadar …` typed on a phone (typographic apostrophe) set the kind's default end and put the time in the note: `ws_person_status_command_read()` read only `'`. Now both, as /remind (`workspace/person-status-command.md`).
- The line under an open agent question said its times in the site's zone: `ws_agent_question_away_for()` passed `date_default_timezone_get()`. Now the reader's own `user.timezone`, else the site's (`workspace/person-status-agents.md`).

## What read clean?
- The rule: kinds, note cleaning and the 80-character count, every end (today, morning with quiet hours, at), a date that does not exist refused, an ended status read as none, the until words.
- The save: only the person and their own `user_id`; the API's 422 on a missing `kind`, its dry run, 403 for an application key, 503 before the column.
- The People block (asker first, at most six, no guest), the instructions' lines, `status` on the person card and members; the Status dialog, the account menu's row, the marks and the composer's lines.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/person-status.md

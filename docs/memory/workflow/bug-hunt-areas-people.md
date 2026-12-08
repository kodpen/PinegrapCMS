---
name: bug-hunt-areas-people
description: Bug hunt of the Workspace team (2026-12-08, PR #14296): disabled accounts left the team, a department save keeps the rows of people taken out of it, what read clean
---

## Which area was it?
- `people`: `includes/workspace/people.php` (who is in the team, briefs, departments, day capacity), the Team and working hours writes in `includes/workspace/team_settings.php` and `includes/settings/workspace_team(.save).php`, and their callers (person card, plan board, mentions, mail rooms, the departments API).

## What was fixed?
- A disabled account (`core/user-disabled.md`) stayed in the team: a manager switched off on the user screen was still offered for tasks, New direct message and mentions, rung, and drawn on the plan board. `ws_team_condition()` and the Team members list (`ws_settings_candidates_condition()`) now ask `user_disabled_at = 0` when the column is there.
- Saving a department deleted every member row and wrote back only people in the team: somebody taken out of the team for a while lost all departments, and came back in none. The save replaces only the team's rows (`ws_settings_department_replaced_where()`); the department's row counts and names only the people its drawer ticks (`ws_settings_department_in_team()`). It said "3 people" over a drawer with two ticked.
- Tests: `tests/workspace_team_people_test.php`.

## What was read and found clean?
- `ws_settings_people_check()` (rank rule, hours, nobody taking themselves out, the default stored as 0), the drawers' locked fields, the department name and archive checks, the own-department mark.
- `ws_capacity()` and the drawer read a stored 0 the same way; `ws_person_edit_url()` follows `edit_user.php`'s rule; mentions, the plan board and mail rooms already keep department members to the team.

## What was left as it is?
- Hours a day 0 and no working day ticked both mean the company default: a person cannot be given no capacity. Documented behaviour, not a fault.
- `chat.php` keeps its own copy of the team rule without the disabled column (outside the area): a disabled former team member may show in the panel chat's list.
- The person card names a department lead who was taken out of the team. Low harm.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-team-settings.md, docs/memory/core/user-disabled.md

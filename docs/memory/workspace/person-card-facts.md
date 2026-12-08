---
name: person-card-facts
description: A person's card facts in a channel (person_card.php, PF6a): the ws_person_card action, who may read it, role, title, status, departments and leads, working day, away days, local time, last seen
---

## What does the card read?
- Panel action `ws_person_card` (channel_id, user_id), answered by `ws_person_card_action()` in `includes/workspace/person_card.php`, dispatched in `includes/panel/workspace.php` beside the channel agents' actions.
- `ws_person_card()` gives the person's brief (`ws_person_brief()`: name, username, role, title, avatar, presence, `status`, the person's own status or null: `person-status.md`) plus `role_label` (`pg_user_role_name()`), `departments`, `workday`, `away`, `clock`, `seen`.
- Null, so "That person could not be found.", for anyone not on the team (`ws_is_team_member()`): a former member, a guest, an application.

## Who may read it?
- A team member who may read the channel (`ws_action_channel()`); `$viewer['member']` false is refused. A guest has no panel session and the guest page gets nothing.
- `seen` (last seen words) only for a manager of the channel (`ws_can_manage_channel()` through `ws_channel_member_seen()`), else '' (owner 2026-11-12, `channel-members-agents.md`).

## Which facts, from where?
- `departments`: `ws_person_card_departments()` over `ws_user_department_ids()` (primary first) and `ws_departments(true)`: id, name, color, `lead` (the person leads it), `leads` (the other leads by name). Archived departments are left out.
- `workday`: `ws_person_card_workday()` over `ws_capacity()`: minutes, `hours` (`ws_minutes_label()`), `days` as ISO numbers (Monday 1; `workdays` bit 0 is Monday).
- `away`: `ws_person_card_away()`: leaves (`kind` leave) on the plan that apply to the person (`ws_event_applies()`: their own, their department's, the company's), ending today or later, within `WS_PERSON_CARD_AWAY_DAYS` (90), at most `WS_PERSON_CARD_AWAY_MAX` (5), each start, end, `now`, `source` plan, title.
- The mail away range (`ws_mail_away()`, IB12) is added as `source` mail without its reply text when it starts within those 90 days; a mail range the plan shows with the same days is not listed twice.
- `clock`: `ws_person_card_clock()`: `user.timezone` (through `pg_timezone_canonical()`), else the site's zone; any name `DateTimeZone` accepts (Etc/Greenwich, Etc/UTC too, not only `listIdentifiers()`); an unknown name counts as none. zone, time (H:i), `other` when not the site's.

## Where does it open and what does it draw? (PF6b, #9688)
- A person's picture and name on a message and in Channel info (`personCardHook()`); a guest, an application or a former member gets none. The message's link to the account is now the card's Edit the user.
- The agent card's frame (`cardShow()`, `cardHook()`, `agentCardPlace()`): face, name, `@username`, role pill, title; departments ("Leads it", the other leads), working day (`personCardDays()`: "Mon–Fri"), local time, last seen, away days; Message (a direct message) and Edit the user for whoever may change the account.
- Under the title, the status line (`personStatusCardLine()`): icon, label, end, the note in quotes; on the reader's own card "Change" or "Set a status" (`person-status-screens-ui.md`).

## What is not on it?
- Open tasks: the owner chose them (`agent-card-look.md`), the architect left them out (channel 3989).
- No schema change of the card's own; the status is `ws_profiles.status` (`person-status-rule.md`). The API route is `GET /workspace/channels/{id}/members/{user_id}` (`workspace-api-person-card.md`). Tests: `tests/workspace_person_card_test.php`, `workspace_person_card_js_test.php`.

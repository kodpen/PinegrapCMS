---
name: bug-hunt-areas-mail-room
description: Bug hunt of a mailbox kept in no channel, its room and the box form's readers (2026-12-08, #14316): two faults fixed, what read clean, what was left
---

## Which area and files?
- Hunted in PR #14316 `[iş] Bug hunt — mailbox room`. A mailbox kept in the mailbox itself (`workspace/mail-room.md`): `includes/workspace/mail_room.php`, the box form's Kept in and readers (`ws_mail_box_save_check()`, `ws_mail_box_form_parts()` in `mail_settings.php`), the save in `includes/settings/mailboxes.save.php`, the department hook in `team_settings.php`; tests `tests/workspace_mail_room_test.php`, `tests/workspace_mail_room_hidden_test.php`.

## What was fixed?
- A person taken out of the team and brought back (Site Settings › Team and working hours, the member's drawer, "Not in the team") stayed out of the rooms that name them or their department when a box or department save had dropped them meanwhile: their mailbox's mail was gone from the E-mails screen until somebody saved the box again. The Team card's save now puts every room in step when somebody leaves or comes back (`ws_mail_room_team_after()`, `ws_mail_rooms_follow_team()`).
- `workspace.php?channel=<room>` of a box that later moved to a channel opened the whole E-mails list: the box was looked up by its current channel only. It is found by the room's conversations too (`ws_mail_room_box_id()`).

## What read clean?
- The pure parts (input, members, plan, URLs, kept in, rooms only), the save's order (room made, then members), the room never offered as a channel to pick, Leave refused, the reach of folder, inbox and highlights on a member change, the refused field marked by its list name in the drawer, the hidden-room inventory test.

## What was left, and why?
- A role change on the user's own edit screen (staff role or Workspace right taken away or given back) does not put rooms in step: no hook exists for it anywhere in the Workspace; access still follows the right (`ws_can_read_channel()` asks `member` first), so nobody reads more than they may.
- A box saved while a chosen person is out of the team drops them from its people: the form lists the team only, as a department's save does.
- More than 200 people ticked are cut to the first 200 by id without a word; no team that size was met.

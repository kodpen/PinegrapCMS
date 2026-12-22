---
name: channel-gone-person
description: The Workspace channels of a deleted, disabled or taken out account: who leaves, who owns them after, the lines, the owner notification, the upgrade pass 11.0.332
---

## What happens to a deleted person's channels?
- `pg_user_delete()` calls `ws_channels_user_deleted()` before the user row goes, while the name can be read. The person leaves every channel they were in: out of the channel, its folder and what their inbox said about it.
- Line: "{name} left the channel: the account was deleted." ("… left the discussion: …"), the name as words, never a mention (`ws_channel_gone_deleted_line()`; `<` and `>` are stripped so no name reads as one).
- A channel they owned passes to the longest member of the team, with "{person} is now the owner of this channel." (`ws_channel_leave_after_line()`, the line of today's leaving). Nobody at all left in a channel other than a public one or a discussion: archived with "Nobody is left in this channel, so it was archived."
- A discussion nobody is left in is concluded with "Nobody is left in this discussion, so it was concluded. It is kept until {date}, …" (`ws_channel_gone_conclude_line()`), naming nobody.
- No line in a direct conversation, a talk with an assistant, a mailbox's own room, an archived channel or a concluded discussion; the membership still goes.

## What happens to a disabled account or one taken out of the team?
- It stays a member, so its channels are in place when it comes back. Only the channels it owns pass on (`ws_channels_user_left_team()`), with one line: "{name} is no longer on the team. {person} is now the owner of this channel." (`ws_channel_gone_owner_line()`); the old owner's row becomes `member`.
- The doors: `pg_user_update()` (Edit User, the users API) asks `pg_user_ws_in_team()` before and after its write, so disabling and a role without the Workspace both count; `ws_settings_people_write()` (the switch "Not in the team" on Team and working hours) asks `ws_user_in_team_now()` per person. A save that leaves the team status as it was writes nothing.
- No member of the team left to take over: the channel keeps its owner, no line.
- A channel a group's access brought them into keeps them too: `ws_group_sync_split()` takes the holders of the access rows, in the team or not (`ws_group_holders_from()`), and only access taken back ends the membership.

## Who becomes the owner, and who is told?
- `ws_channel_gone_successor()`: the member in it longest (`joined_at`, then id) who is in the team now (`ws_team_condition()`: not disabled, not taken out). Leaving (`ws_channel_leave()`) asks the same first and only with nobody of the team in the channel takes any member, so a channel with members is not archived; a gone person's channel never goes to another gone person.
- The new owner gets the inbox kind `owner` (#15875), never when they are the one who deleted, disabled or took the person out (`ws_channel_gone_tell_owner()`). `pg_user_delete()` takes the deleting account as `$editor_id` from Edit User, the user list's Delete and the users API.

## What did the upgrade do for running sites?
- Step 11.0.332 `upgrade_2026_11_0_ws_channel_owner_gone()` runs `ws_channels_owner_gone_pass()` once; no schema change. Memberships of accounts deleted before are deleted without a line. Each channel (not direct, assistant or mailbox, not archived) whose owner is deleted, disabled or out of the team passes on, with the owner line of a disabled owner or, for one deleted before (no name left), "{person} is now the owner of this channel."; the notification without a push.
- `ws_people()` names a deleted account by a stand-in ("Former member"), so `ws_channel_gone_person_name()` asks the user row first; without it the pass wrote "Former member is no longer on the team".
- Rerun: finds only channels nobody of the team could take over and changes nothing (sandbox run twice, #15898).
- Decision: `workflow/decisions-made-workspace-72.md` ("Silinen ayrılır, devre dışı kalan üye kalır"). Tests: `tests/workspace_channel_gone_test.php`.

Related: docs/memory/workspace/channel-event-lines-rule.md

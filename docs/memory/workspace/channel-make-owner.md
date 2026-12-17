---
name: channel-make-owner
description: Handing a Workspace channel over: "Make the owner" in Channel settings' People, its confirm, POST /workspace/channels/{id}/owner, who may and who may be made
---

## Where is it?
- Channel settings, the People and agents tab (`channelPeople()` in workspace.js): a member's row has a "⋯" button ("More for {person}") opening a menu with "Make the owner" and "Remove from the channel". Before, the row had only a cross that removed at once.
- Never on the owner's row. "Remove from the channel" is not on the viewer's own row; "Make the owner" is (a staff member may take a channel over).
- The menu shows "Make the owner" only to a manager (`channel.can_manage`), for a member of the team (`BOOT.people`), not a former member, in a public or private channel that is not archived. Agents and guests are not in `members`, so they never get a row there.
- Confirm in the look's dialog (`ask()`): "Make {person} the owner of #{channel}?", under it "The present owner stays a member of the channel.", buttons "Make the owner" and "Cancel". After it the tab is drawn again with "Owner" on the new row.

## What does the server do?
- `ws_channel_make_owner()` (channels.php), called by the panel's action `ws_channel_owner` and by `POST /workspace/channels/{id}/owner` (`ws_api_channels_owner()`): `ws_channels.owner_user_id`, the old owner's role `member`, the new one's `owner`.
- The line "{actor} made {person} the owner of this channel." (`ws_channel_owner_line()`, mentions, written by `ws_message_system()`, so it rings nobody).
- The inbox kind `owner` ("You are now the owner of #{channel}", `channel-join-leave-lines.md`) to the new owner, unless they did it themselves.

## Who may, and who may be made?
- `ws_channel_owner_refusal()` (pure), in this order: a direct message, a mailbox's room and a talk with an assistant `kind` (nobody hands them over); a discussion `thread` (it keeps its starter); an archived channel `archived`; not `ws_can_manage_channel()` `forbidden`; the owner already `owner`; not in the channel `not_member`; not on the team now (`ws_team_condition()`: disabled, taken out, no Workspace right) `not_team`.
- The API answers `forbidden` with 403, `not_member` with 409, the rest with 422; it has `dry_run`. The action is classed `manage` in `ws_direct_action_classes()`.
- Tests: `tests/workspace_channel_owner_test.php`.

## Why?
- Owner (2026-12-16, `workflow/decisions-made-workspace-73.md`): the owner, or staff who manage the channel, hands it over by hand; built by #15910 (`channel-comforts.md`). Until then a channel changed owner only when its owner left (`ws_channel_leave()`).

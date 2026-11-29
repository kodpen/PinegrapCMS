---
name: chat-direct-messages-steps-2
description: Plan chat-direct-messages, CD2: the channel kind direct on the server: the migration step, who may talk, the pair's row, read and post gates, the action classes, the readers' inventory, files, notices
---

## Where is the plan?
- `chat-direct-messages.md`; CD1: `-steps.md`; the precedent: `workspace/mail-room.md` and `tests/workspace_mail_room_hidden_test.php`.

## CD2: the schema
- One migration step in the open version: `ws_channels.kind` gains `direct`, by `install_modify_column()` when the value is missing, written as the `mailbox` step is. Rerun twice on a dev database. The owner's yes is poll 274; the PR body names the `[SCHEME]` item.
- Nothing else is added. A probe (`ws_direct_ready()`) keeps the code silent between the files and the upgrade.

## CD2: who talks, and the pair's row
- Module `includes/workspace/direct.php`. `ws_direct_on()`: the probe and `pg_chat_enabled()`. It does not ask the Workspace's switch.
- `ws_direct_can_pair()` (pure): two different accounts, both `ws_rights()['member']`.
- `ws_direct_open($viewer, $user_id)` finds the row of kind `direct` whose members are exactly the two, or makes it: no name, topic, owner, department or contact; both people members with notify `all`. Two rows made at once are settled by keeping the lower id and deleting the empty other.
- `ws_directs_for($viewer)`: the person's direct messages that hold a line, newest line first, each with the other person's brief (name, picture, presence from `user_online_timestamp`) and the unread count.

## CD2: the gates
- `ws_can_read_channel()`: for `direct`, membership and `ws_direct_on()`; never an inspection. `ws_can_post_channel()`: also that the other person is still of the team; if not the talk is read only. `ws_can_manage_channel()`: false.
- Every action of `ws_handle_action()` that takes a channel is classed for a direct message in one pure list: `message` (it answers), `item` and `manage` (refused with "A direct message takes messages only."). The check sits where the action's channel is resolved (`ws_action_channel()`). `tests/workspace_direct_actions_test.php` reads the cases and fails on one that is not classed.
- `message` is: send, edit and delete one's own, a reply, a reaction, a file and a group of files, voice, mark read, the notify choice, search in the talk, the sync, a call where calls are on. The step lists in the PR what it classed and why.

## CD2: who never reads one
- The readers' inventory gains the kind: every reader of `ws_channels` in `tests/workspace_mail_room_hidden_test.php`'s list says what it does with `direct`: lists, pickers, `#` references, the first-channel and name-taken checks, the timeline, the calendar, Today, the audit list and the export leave it out by name.
- `ws_api_channel_or_404()` answers not found; no `ws_event()` emitter sends a webhook for one; no flow start and no agent's wake rule or brief sees one; the two message searches give its lines to its two people only. Each is held by a test beside the inventory.

## CD2: files and notices
- `get_file.php`'s Workspace gate opens a direct message's file to its two people only. The step reads how a private channel's folder shows in the File Manager, holds a direct message's folder to its two people, and says what it found in the PR.
- A line notifies the other person as a mention does: the push and the bell by the notify choice, quiet hours and the person's status as for any message. The step reads `includes/workspace/notify.php` and names the path in the PR.
- The Privacy centre's inventory and a person's export name direct messages where they name Workspace messages.

## CD2: tests and memory
- `tests/workspace_direct_test.php`: the pair rule, the three gates by kind and by the other person's state, the classes, the hidden readers, the file verdict.
- New `workspace/direct-messages.md`: the kind, who talks, the gates, what never reads one.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-3.md

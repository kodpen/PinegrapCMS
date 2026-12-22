---
name: direct-messages
description: Direct messages on the server: the channel kind direct (step 11.0.294), who may talk, the pair's row, the read/post/manage gates, the action classes, what never reads one, files and notices
---

## What is a direct message?
- Owner (2026-11-29, poll 274): a talk between two people of the team is a `ws_channels` row of kind `direct` whose two members are its people (`includes/workspace/direct.php`). No name, topic, owner, department or contact; both members `member` with notify `all`. Value added by step 11.0.294; `ws_direct_ready()` keeps the code silent until then.
- On while the chat is on: `ws_direct_on()` = the probe and `pg_chat_enabled()`, never the Workspace's switch. The team is `ws_rights()['member']`.

## Who talks, and how is the pair's row found?
- `ws_direct_can_pair()` (pure): two different accounts, both of the team.
- `ws_direct_open($viewer, $user_id)` finds the row whose members are exactly the two (`ws_direct_pair_ids()`, oldest first) or makes it. Two made at once: the higher id is deleted while it holds no line.
- `ws_directs_for($viewer)`: the person's direct messages holding a line, newest first, with the other person's brief (`ws_person_brief()`), unread count and `read_only`. At most 200.

## What are the gates?
- `ws_can_read_channel()`: membership, `ws_direct_on()`, no application but the own API session (`api/api-workspace-directs.md`); no inspection.
- `ws_can_post_channel()`: also not archived and the other person still of the team and not disabled (`ws_direct_reachable()`; `ws_rights()` alone still calls a disabled account a member), else read only (`ws_direct_post_verdict()`). `ws_can_manage_channel()`: false.
- These gates live in `access.php`: the panel frame loads it without the module (`panel_frame_workspace_test`).
- Actions: `ws_direct_action_classes()` classes each action as `message`, `item` or `manage`; only `message` answers, the rest say "A direct message takes messages only.", an action not classed too. Checked in `ws_action_channel()` by `ws_action_current()`, and before the switch of `ws_handle_action()` for item/manage actions naming a direct message by `channel_id` or `message_id` (`ws_direct_request_refusal()`).
- `message`: send, edit/delete one's own, react, forward, files and groups, file edits, the files list, saved replies, notify choice, search, sync, calls, person card. Pins, highlights, checklist ticks and new documents are refused.
- `tests/workspace_direct_test.php` fails on a case of `ws_handle_action()` that resolves or gates a channel and is not classed.

## What never reads one?
- Every reader of `ws_channels` is classed for `direct` in `tests/workspace_mail_room_hidden_test.php`: lists, sidebar, `#` search, name-taken, first channel, timeline, calendar, notice count and Mark all as read leave it out by name (`kind NOT IN (…, 'mailbox', 'direct')`).
- `ws_api_channel_or_404()` answers not found but in its people's reads; the channel export answers not found; Today's talk skips it; `ws_agent_reach_rows()` gives no agent.
- `pg_announce()` and `ws_event()` drop a Workspace event whose channel is direct (`ws_direct_event_quiet()`): no webhook, flow start, scheduled action or Slack/Teams/Telegram target.
- The two message searches give its lines only to its two people.

## How are files and notices held?
- `pg_ws_channel_file_verdict()`: its two people while of the team (#14652); staff never. Its folder is named "Direct message <id>" (`ws_channel_folder_id()`), granted to its members, and `pg_explorer_folder_map()` drops it for everybody else, so staff never meet it in the File Manager.
- A line notifies the other person as a mention: `ws_message_send()` adds them to the tags `ws_message_notify_mentions()` reads (`ws_direct_notice_tokens()`), then `ws_notify()` writes the inbox line, the bell and the push by notify choice and quiet hours. The place reads "Direct message" (`ws_inbox_place()`).
- The Privacy centre's inventory and a person's export name no Workspace messages.

## What does it not do?
- No MCP, close of the whole talk or agent: `direct-messages-scope.md`. Screens: `direct-messages-screen.md`.

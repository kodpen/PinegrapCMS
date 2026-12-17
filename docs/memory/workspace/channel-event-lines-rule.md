---
name: channel-event-lines-rule
description: The rule that every change of a Workspace channel or of who is in it writes a quiet system line, the guard test that holds it, what stays silent and why, and which file lists each event's line
---

## What is the rule?
- Owner (2026-12-16): every event that changes a channel or who is in it writes a system line in that channel; "bu tarz eksiklerle ileride uğraşmak istemiyorum" (`workflow/decisions-made-workspace-72.md`).
- Built in 2026.11.0 by #15846, #15875, #15893, #15840, #15842, #15898 and the guard #15911. No table, column or setting: the two new inbox kinds fit `ws_inbox.kind` (`varchar(20)`).
- The line is written with `ws_message_system()` in the function that makes the change, never in a caller: the panel, the API, the MCP door and the scheduled runs call the same function, so all of them meet the line.
- Its form is that of the lines there before: the actor as `<@user:N>`, names in “ ”, through `lang()` with its Turkish (`tools/tr_add.php`). A save that changes nothing writes nothing; a save that changes several things writes one line naming them.

## Are the lines quiet?
- Yes. `ws_message_system()` writes a `sender_kind = 'system'` row and moves the channel's last message, nothing else: no `ws_notify()`, push, webhook or agent wake, and every unread count leaves `sender_kind = 'system'` out. Each area's test checks the three.
- Two events also notify, as new `ws_inbox` kinds drawn like `invited`: `removed` (somebody removed by another) and `owner` (the channel passed to you). Never to the actor (`channel-join-leave-lines.md`).

## Which channels take no line?
- An archived channel (but its own archiving), a direct conversation, a talk with an assistant and a mailbox's own room (but its readers' lines); a guest's room takes none of the state lines. Each area has its `*_due()` check.

## Which file lists the lines of each event?
- People joining, leaving, removed, the owner passing on, the last one out, a department's people: `channel-join-leave-lines.md`.
- Name, topic, customer, department, watch switch, summary, group: `channel-state-lines.md`.
- Agents added, changed, removed, deleted: `channel-agent-lines.md`.
- A mailbox, its room's readers, a table, a GitHub repository, a flow's home, a guest's link running out: `channel-tie-lines.md`.
- A deleted, disabled or taken-out person and the upgrade pass: `channel-gone-person.md`.

## What stays silent, and why?
- The icon and the colour, the board's stages, a kept version's name, mute and notification settings: Owner (2026-12-16), they do not change what the people of the channel meet.
- An agent's prefix (under another rule), tier and loop guard; a discussion deleted at its date (its conclude line named the date); a note moved into a channel (its card is the telling); a table made in a channel (its card).

## What holds the rule in place?
- `tests/workspace_channel_event_lines_test.php` reads every function in `includes/workspace/`. One whose SQL puts `ws_channel_members` rows in or out, changes a member's `role`, writes `ws_channel_agents`, or sets a channel's `name`, `topic`, `owner_user_id`, `kind`, `group_id` or `archived_at` must call `ws_message_system()` (itself or through a function it calls) or stand on `ws_channel_event_lines_test_silent()` with its reason.
- The list today: `ws_talk_open()`, `ws_direct_open()`, `ws_direct_move_channel()` (no lines there), `ws_mail_room_ensure()` (its readers' lines come from `ws_mail_room_sync()`), `ws_channel_gone_pass_on()` (its callers write the owner line), `ws_threads_purge()` (the conclude line named the date). A name on the list that no longer changes a channel, or now writes a line, fails too.
- Read marks, pins, mute and the like (`last_read_id`, `pin_hidden`, `pinned_message_id`) are not events and are not read.
- A new owner change (Make the owner, `POST /workspace/channels/{id}/owner`) writes `owner_user_id`, so the guard asks it for its line.

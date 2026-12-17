---
name: channel-state-lines
description: The system lines a channel writes when the channel itself changes: name, a discussion's title, topic, customer, department, watch switch, summary, group (channel-event-lines CEL3)
---

## Which lines does a change of the channel write?
- Name: "{actor} renamed the channel from “{old}” to “{new}”."; a discussion: "… renamed the discussion from …".
- Topic: "{actor} set the topic: {topic}", or "{actor} cleared the topic."
- Customer: "{actor} tied this channel to {customer}." / "{actor} took this channel's tie to {customer} away.", the customer as its record tag (`<#contact:N>`), so each reader sees what they may; a changed customer writes both.
- Department: the same pair with its name in “ ”; a department deleted since writes no away sentence.
- Watch switch: "{actor} turned on “Write the events of the records tied to it in the channel”." / "… turned off …", the switch's label.
- Summary: "{actor} changed the channel's summary.", never its words; only when the text changed.
- Group: "{actor} moved this channel to the group “{name}”." (into one or from one to another), "… out of the group “{name}”."; the same group writes nothing.
- Owner (2026-12-16): what changes a channel writes a line (`workflow/decisions-made-workspace-72.md`).

## Where is it written?
- Module `includes/workspace/channel_state_lines.php`. `ws_channel_update()` and `ws_thread_rename()` call `ws_channel_state_lines_write($before, $actor_id)`: it reads the channel after the save and lays `ws_channel_state_facts()` of both rows against each other in the pure `ws_channel_update_line()`.
- A save that changes several things writes one line, a sentence each, joined by a line break. A save that changes nothing (or only the colour or the icon) writes nothing.
- `ws_channel_set_summary()` writes `ws_channel_summary_line()`; `ws_channel_move_group()` writes `ws_channel_group_line()` (not on its preview).
- The panel and the API call these same functions; never write the line in a caller.

## Which channels take them?
- `ws_channel_state_line_due()`: a public or private channel and a discussion, not archived. A direct conversation, a guest's room, a talk with an assistant and a mailbox's own room take none.

## Are they quiet?
- Through `ws_message_system()` alone: no ring, not counted as unread (the count leaves `sender_kind = 'system'` out), no agent woken. Test: `tests/workspace_channel_state_lines_test.php`.

Related: docs/memory/plans/channel-event-lines-list.md, docs/memory/workspace/channel-join-leave-lines.md, docs/memory/workspace/channel-tie-lines.md

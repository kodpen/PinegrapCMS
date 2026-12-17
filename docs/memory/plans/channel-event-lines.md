---
name: channel-event-lines
description: Plan (owner 2026-12-16): every event that changes a Workspace channel or who is in it writes a system line; two notify; a gone person's channels; a guard test; steps CEL1-CEL7
priority: 6
---

## What is it for?
- Owner (2026-12-16): a person joined a public channel and the channel said nothing; "bu tarz eksiklerle ileride uğraşmak istemiyorum". The decisions: `workflow/decisions-made-workspace-72.md`.
- The events, their lines and what stays silent: `plans/channel-event-lines-list.md`.

## What holds for every line?
- Written with `ws_message_system()` into the channel the event is about, in the form of the lines there today: the actor as `<@user:N>`, names in “ ”, through `lang()` with its Turkish (`tools/tr_add.php`).
- It rings nobody, is not counted as unread (the unread count already leaves `sender_kind = 'system'` out) and wakes no agent: each step has a test of the three.
- The screen and the API call the same function for each event; the line is written in that function, never in a caller.
- A save that changes nothing writes nothing; a save that changes several things writes one line naming them.
- An archived channel gets no line but its own archiving; a talk with an assistant, a direct conversation and a mailbox's own room get none of these lines but where the list says so.
- The two notifications are new `ws_inbox` kinds, `removed` and `owner` (the column is `varchar(20)`; no schema change), drawn and counted as `invited` is, opening the channel, or the Workspace when the person no longer reads it. Never to the actor.
- No setting, no table, no column. A step that cannot do without one asks (Working mode 10).

## The steps (claim as `[plan:channel-event-lines] CEL1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed. No step draws a new screen: a line is drawn as the system lines of today.

- CEL1 (S) `free` Joining and leaving: `ws_channel_join()`, `ws_channel_leave()` in a public channel too, the people a saved department brings in, the `removed` notification in every kind of channel. Tests, red first.
- CEL2 (S) after CEL1, the same file: the owner passing on with the `owner` notification; the last person leaving a channel (the leave line, then the archive line) and a discussion (the conclude line with its date).
- CEL3 (M) `free` after CEL2: the channel itself, in `ws_channel_update()`, `ws_channel_set_summary()`, `ws_channel_move_group()`, `ws_thread_rename()`.
- CEL4 (M) `free` Agents: `ws_channel_agent_save()`, `ws_channel_agent_remove()`, `ws_agent_delete()`.
- CEL5 (M) `free` What is tied to a channel: a mailbox and its room's people, a table, a GitHub repository, a flow's home; a guest's link running out, written by the Workspace's own tick, once.
- CEL6 (M) `free` after CEL2: a person who is gone (`fn/user_write.php` and where an account is disabled or taken out of the team), with the one-time pass of the channels whose owner is already gone, as a migration step of the open version that changes no schema and may run twice.
- CEL7 (S) `free` after CEL1 to CEL6: the guard. `tests/workspace_channel_event_lines_test.php` reads `includes/workspace/` and fails when a function that writes `ws_channel_members`, `ws_channel_agents` or a channel's name, topic, owner, kind, group or archive state neither writes a line nor stands on the test's list with its reason. Memory `workspace/channel-event-lines.md` with the rule as a key rule of the folder; the architect deletes this plan after it.

Related: docs/memory/plans/channel-event-lines-list.md, docs/memory/workflow/decisions-made-workspace-72.md

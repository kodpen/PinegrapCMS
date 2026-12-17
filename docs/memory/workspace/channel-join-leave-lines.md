---
name: channel-join-leave-lines
description: The system lines a Workspace channel writes when people join, leave or are removed, the owner passes on or nobody is left, a department's people brought in; the removed and owner notifications
---

## Which lines do people coming and going write?
- `ws_channel_join()`: "{person} joined the channel" (`ws_channel_join_line()`), only on a real join of a public channel that is not archived.
- `ws_channel_leave()`: in every kind of channel, a public one too, "{person} left the channel" / "… left the discussion", or "{person} was removed by {actor}" (`ws_channel_leave_line()`). None in a concluded discussion or an archived channel.
- After the leave line, what followed it (`ws_channel_leave_outcome()`, `ws_channel_leave_after_line()`): the owner went out and the channel passed to its longest member, "{person} is now the owner of this channel." ("… of this discussion."); the owner went out last of a channel other than a public one, which is archived, "Nobody is left in this channel, so it was archived." A public channel nobody is left in keeps its owner and gets no line.
- The last person out of a discussion concludes it (`ws_thread_conclude_left()` through `ws_thread_conclude()`) with the conclude line of a person's Conclude, "{person} concluded the discussion. It is kept until {date}, …" (`ws_thread_conclude_line()`), naming who left last.
- `ws_settings_department_save()`: the people the save really brought into the department's channel, one line, "The department “{name}” brought {people} into this channel." (`ws_channel_department_line()`). None when nobody new came in or the channel is archived.
- The panel and the API call these same functions, so both write the line; never write it in a caller.
- Before (until the channel-event-lines work): joining wrote nothing and leaving a public channel wrote nothing. Owner (2026-12-16): "Satır yazılsın, zil çalmasın"; `workflow/decisions-made-workspace-72.md`.

## Does a line ring, count or wake?
- No. `ws_message_system()` writes a `sender_kind = 'system'` row and moves the channel's last message, nothing else: no `ws_notify()`, push, webhook or agent wake. Every unread count leaves `sender_kind = 'system'` out. `tests/workspace_channel_join_leave_lines_test.php` holds it.

## What does the new owner get?
- The inbox kind `owner`: "You are now the owner of #{channel}", bell short form "You are now the owner of a channel", bell alone as `invited`, opening the channel. Not when the new owner is the actor, nor in a direct conversation or a talk with an assistant.
- The same kind when a manager hands the channel over with "Make the owner" (`channel-make-owner.md`), with its own line "{actor} made {person} the owner of this channel.".

## What does a removed person get?
- Somebody removed by another (`ws_channel_leave()` with a user id not the actor's), in every kind of channel, gets the inbox kind `removed`: "{actor} removed you from #{channel}", bell short form "{actor} removed you from a channel", bell alone in the tools dock (`ws_notice_tool_kinds()`), as `invited` is. Never the actor; leaving on one's own notifies nobody.
- It is written after `ws_inbox_reach_lost()`, and the row outlives the reach: `ws_inbox_kind_outlives_reach()` lets `ws_inbox_row_visible()` keep it while the channel exists, and `ws_inbox_reach_lost()` leaves `removed` rows alone. It opens the channel while the person reads it, else `workspace.php`.

Related: docs/memory/plans/channel-event-lines.md, docs/memory/plans/channel-event-lines-list.md, docs/memory/workspace/discussion-leave-hunt.md

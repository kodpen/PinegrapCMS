---
name: channel-event-lines-hunt
description: Bug hunt of the channel event lines and a gone person's channels (2026-12-22, #17871): the five faults fixed, the three issues opened, what read clean
---

## What was the area?
- The lines a channel writes about itself (`channel_state_lines.php`, `channel_tie_lines.php`, the agent lines of `agents.php`, the group lines of `groups.php`, the leaving and owner lines of `channels.php`) and `channel_gone.php`.

## What was fixed? (#17871)
- A disabled person, or one taken out of the team, was put out of every channel a group had brought them into at the next change of the group, with "… left this channel: the access that brought them in has ended.", though their access stood (`ws_group_holders_from()`, `channel-gone-person.md`).
- A group taken away moved its channels up or out without a line; now each says so before the line of who left (`ws_channel_group_line_write()`).
- An archived channel in a group got the lines of people coming and going; its people still change, without a line.
- A topic was cut at 120 characters in its line: a web address in it opened another page, a record tag read as raw text.
- An agent added to or removed from a discussion was said of "this channel"; the Turkish of "was removed by" named a channel in a discussion too.

## What went to issues?
- #17880: an owner who leaves can hand the channel to a disabled member. #17881: a deleted account keeps its rows of access on groups. #17882: the bar of an open discussion keeps a deleted person until a reload.

## What read clean?
- Unread counts, Read all, "mark unread", the briefing, home and the guest page leave system lines out; no line notifies, pushes or wakes an agent.
- A line cannot be pinned, forwarded, reacted to, marked, highlighted, edited, deleted or turned into a discussion.
- Search keeps the channel's own right for every row; the API gives a line as `kind` system with `sender` null and its text read with the reader's rights (a customer's tag too); the export writes it under "Workspace".
- One save of several things writes one line; a save that changes nothing writes none; the ties of mailbox, table, repository and flow write in the channel left and the one come to.

## What is left as it is?
- The API takes a system line's id as `parent_id`: an agent named in a table or a comment answers under such a line.
- A line keeps the language and the names of the moment it was written.

Related: docs/memory/workspace/channel-event-lines-rule.md, docs/memory/workspace/channel-gone-person.md, docs/memory/workspace/workspace-groups-hunt.md

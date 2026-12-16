---
name: channel-comforts-parts
description: Plan channel-comforts, the parts: how Mark as unread, "Make the owner", the typing line and the grouped message menu are put together, screen by screen
---

## How is Mark as unread put together? (CHC1)
- A message's menu gets "Mark as unread", on any message but a system line. It sets the person's own read mark to the message before it (`ws_channel_members.last_read_id`; today `ws_channel_mark_read()` only moves it forward), so that message and all after it count as unread. Nobody else's mark, no notification and no read receipt changes.
- The open channel then holds the mark: it does not read itself again until the person leaves it and comes back, or writes in it. The "New messages" line is drawn above the marked message at once.
- The Workspace list's row shows the count as for any unread channel; Unread keeps the row.
- In a channel the person only reads without having joined, the entry is not shown: there is no mark to move.

## How is handing a channel over put together? (CHC2)
- Channel settings, People and agents: a member's row gets a "⋯" menu holding "Make the owner" and the row's "Remove from the channel" of today, shown to the owner and to staff who manage the channel. Not on the owner's own row, an agent or a guest.
- A confirm in the look's dialog: "Make {person} the owner of #{channel}?", saying that the present owner stays a member. "Make the owner", "Cancel".
- After it: the People list redrawn with "Owner" on the new row, the line "{actor} made {person} the owner of this channel.", and the `owner` notification to the new owner.
- Only a member who is on the team can be made owner. A direct message, a mailbox's room and a talk with an assistant have no owner to hand over; a discussion keeps its starter.

## How is the typing line put together? (CHC3)
- One quiet line in the small second text colour, right above the writing box, never moving the messages: "{name} is typing…", "{name} and {name} are typing…", from three people on "Several people are typing…". The writer never sees their own.
- A browser whose writing box changed in the last 4 s says so with its next `ws_sync` of that channel: no request of its own. Sending or emptying the box clears it at once.
- The server keeps the marks in a stamp file per channel under `data/temp`, as a live call's stamp (`workspace/calls-signalling.md`): a channel nobody writes in costs one file check and no query. A mark older than 8 s is not shown and is swept.
- Agents and assistants write no mark; their work shows in their own waiting line. Where `data/temp` cannot be written the line is simply not shown.

## How is the message menu grouped? (CHC4)
- First list, at most twelve rows: the emoji row; "Reply", "Start a discussion"; "Copy the text", "Copy the link"; "Make of it ›"; "More ›"; then on the person's own message "Edit" and "Delete", after a divider.
- "Make of it ›": "Make a task of it", "Save to my notes", "Mark as a decision", "Mark as a channel note".
- "More ›": "Mark as unread", "Pin to the top", "Translate", "Ask for read receipts", "Who has seen it", "Choose messages", "Forward as e-mail", "Copy as reference", and a picture's "View the picture" and "Edit in Artifact Canvas".
- With a pointer a submenu opens beside its row on hover and on a click, kept inside the window. On touch it takes the list's place, with a first row "‹ Back". Keys: Right or Enter opens, Left or Escape goes back one list; `aria-haspopup` and `aria-expanded` on the row.
- An entry not offered for the message is left out as today; a submenu with one entry left shows that entry in the first list in its place.
- The hover bar of a message keeps its buttons of today.

Related: docs/memory/plans/channel-comforts.md

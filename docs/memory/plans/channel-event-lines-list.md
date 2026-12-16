---
name: channel-event-lines-list
description: Plan channel-event-lines, the list: each silent channel event found on 2026-12-16, the line it gets, who is notified, and what stays silent with its reason
---

## Which lines does who is in the channel get? (CEL1, CEL2, CEL6)
- Joined a public channel on their own: "{person} joined the channel".
- Left a public channel, or was removed from it: the lines of a private channel today, "{person} left the channel", "{person} was removed by {actor}". The removed person gets the `removed` notification, in a private channel and a discussion too: "{actor} removed you from #{channel}".
- A department saved in Team and working hours brings its people into its channel: "The department “{name}” brought {people} into this channel.", one line for them all.
- The owner left and the channel passed on: "{person} is now the owner of this channel.", after the leave line; the new owner gets the `owner` notification.
- The last person left a private channel: the leave line first, then the archive line, "Nobody is left in this channel, so it was archived."
- The last person left a discussion: the conclude line a person's concluding writes, with the date it is kept until.
- A deleted person: "{name} left the channel: the account was deleted.", the name as words, never a mention; then the owner line where they owned it.
- A disabled account or one taken out of the team: no leave line; where they owned the channel, "{name} is no longer on the team. {person} is now the owner of this channel."
- A public channel nobody is left in keeps its owner as written: staff manage a public channel whoever owns it.

## Which lines does the channel itself get? (CEL3)
- The name: "{actor} renamed the channel from “{old}” to “{new}”."; a discussion: "{actor} renamed the discussion from “{old}” to “{new}”."
- The topic: "{actor} set the topic: {topic}", or "{actor} cleared the topic."
- The summary: "{actor} changed the channel's summary.", without its words.
- The customer, the department: "{actor} tied this channel to {name}." and "{actor} took this channel's tie to {name} away."
- The group: "{actor} moved this channel to the group “{name}”.", or "… out of the group “{name}”."
- The watch switch: a line saying which way, in the words of the switch's label.

## Which lines do agents get? (CEL4)
- Added: "{actor} added the agent {agent} to this channel: {how it wakes}."; removed: "{actor} removed the agent {agent} from this channel."
- The wake rule or the allowed switch changed: "{actor} changed how {agent} wakes here: {how it wakes}."
- The agent deleted: "The agent {agent} was deleted and no longer answers here.", in each channel it was in.
- Its prefix, tier and loop guard write nothing: they do not change what the people of the channel meet.

## Which lines do tied things get? (CEL5)
- A mailbox: "{actor} tied the mailbox {address} to this channel." and "… took the mailbox {address} away from this channel."; moved from one channel to another, a line in each.
- A mailbox's own room, whose people follow its settings: "{people} now read this mailbox." and "{people} no longer read this mailbox."
- A table, a GitHub repository, a flow's home: the same pair of sentences with the thing's kind and name; a move writes in both channels. The Site Log lines of today stay.
- A guest's link ran out by itself: "The link of {guest} ran out.", written once by the Workspace's tick; a link taken back by a person keeps its line of today.

## What stays silent, and why?
- The icon and the colour, the board's stages, a kept version's name, mute and notification settings: decision of 2026-12-16.
- A discussion deleted at its date: the conclude line named the date.
- A note moved into a channel: its card in the channel is the telling.

Related: docs/memory/plans/channel-event-lines.md

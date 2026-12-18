---
name: workspace-list-branches-chats
description: Plan workspace-list-branches, step WL2 in words: one "Chats" section for direct messages and assistants, "Site visitors" only with a conversation, the one-line empty group, "Channels +"
---

## "Chats" (boards 2 and 3)
- "Direct messages" and "Assistants" become one section under one heading, "Chats". Its "+" opens a new direct message as today; its fold is the `directs` key. The keys `threads` and `assistants` are no longer read.
- First the people, with today's rows (face, online dot, unread count, the call's "⋯") and "Show all". Under them, when there is an assistant, a hairline (the one that closes the pinned channels), then the assistants with today's rows (the last line's time, a dot while an answer waits).
- "AI Chat" moves from "Site visitors" to the end of the assistants; its address stays (`?chat=ai`).
- Direct messages off: the row to the Chat switch stands where the people would, for a person who may turn it on.
- Shut, the heading carries the unread direct messages' count, or a dot when only an assistant's answer waits.
- Unread keeps people with unread messages and assistants with a waiting answer. The filter's own count adds assistants to channels, discussions and people; today it leaves them out.
- The list drawn while the Workspace is off (talks only) takes the same section.

## "Site visitors" (board 3)
- Drawn, heading and all, only while the person has a conversation with a visitor; its rows, count and fold as today (`workspace/direct-messages-site-visitors.md`).

## The empty group (board 2)
- One line, "No channels yet" (`--pg-text-count`, `--pg-fg-3`), for everybody, in place of the two-line help. While a channel is dragged the group is a drop place with today's dashed frame.

## "Channels +" (boards 2 and 6)
- The Channels heading ends in the button "Chats" has (`ws-side-section-add`). For a person who manages groups it opens the Workspace's context menu (`ws-ctx`) under the button, with "New channel" and "New group"; Escape and a press outside shut it, the arrow keys walk it. For anybody else it opens a new channel at once.
- The "New group" row leaves the list. The foot's "New channel" and the head's "+" stay.

Related: docs/memory/plans/workspace-list-branches.md, docs/memory/plans/workspace-list-branches-screens.md, docs/memory/workspace/workspace-list-branches-drawing.md

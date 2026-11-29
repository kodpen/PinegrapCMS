---
name: chat-direct-messages-steps-3
description: Plan chat-direct-messages, CD3: direct messages in the Workspace's list and channel view: the section, starting one, the talk's head, lines and composer, tests, screen check
---

## Where is the plan?
- `chat-direct-messages.md`; CD2: `-steps-2.md`; board S3 of `ui/chat-entry-drawing.md`; the list today: `workspace/workspace-menu-list.md`.

## CD3: the list (board S3)
- `ws_side_payload()` gains the person's direct messages (`ws_directs_for()`, under `ws_direct_on()`); `workspace_side.js` draws the section "Direct messages" after Channels and My discussions, over the tools dock, closable as the other sections.
- A row: the person's picture with the presence dot, the name, the unread count; the open one marked; newest line first; at most 20, then "Show all (n)". All / Unread applies. No drag, pin or group.
- Under it one row "Site visitors" with the chat's unread count, which opens the chat page of CD1 (CD6 puts the talks in its place). With it, a team member's own "Chat" row of CD1 is not drawn while the Workspace is on.
- The Workspace row's count gains the direct messages' unread and the chat's.

## CD3: starting one
- The section's "+" and the head's round "+" offer "New direct message": a small window with a search field and the people of the team (picture, name, role, presence or last seen), those online first. Choosing one opens the talk (`ws_direct_open()`).
- `workspace.php?direct=USER` finds or makes the talk and goes to its `?channel=N`. The person card's Message and the palette's person entry go there; so do the two doors of CD1 for a person of the team, and the chat page's "New conversation".

## CD3: the talk in the channel view
- Head: back on a phone; the picture and name (a press opens the person's card), under it "Online" or the last seen in the chat's words; search in the talk; the call button where calls are on; "…" with Notifications only. No tags, people count, tabs, share mark or channel info.
- Lines as a channel's. Hover bar: the reaction and Reply; More: Copy text, and Edit and Delete on one's own (`tests/workspace_message_bar_test.php` gains the case).
- Composer: the channel's, with "Message {name}"; `@` offers nobody and `/` only what CD2 classed `message`. Empty talk: "This is the start of your direct messages with {name}."
- The other person no longer of the team: the composer gives way to "{name} is no longer in the team. The talk can still be read."
- Tests: the payload's gates, order and limit; the head's parts; the bar. Sandbox with two staff accounts: text, a file, a reaction, a reply, edit, delete, the counts, All / Unread; 1,440 and 390 px, light and dark. Memory: new `workspace/direct-messages-screen.md`.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-4.md

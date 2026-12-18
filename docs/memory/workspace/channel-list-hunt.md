---
name: channel-list-hunt
description: Bug hunt of the Workspace list (2026-12-18, #16275): Chats, discussion branches, Site visitors, the empty group, Channels "+", pinning, search, All / Unread; what was fixed, read clean, left
---

## What was looked at?
- The Workspace list after the workspace-list-branches plan (#16210, #16237), on a sandbox at 1440 and 390 px, light and dark, comfortable and compact: no channels but the starter, all read, a row of every kind (pinned, group, subgroup, empty group, a channel not joined holding a followed discussion, a branch of seven, a person, AI Chat, a site visitor), the longest channel, group and visitor names, the talks-only list (Workspace off) and its search.

## What was fixed?
- Alt+Up / Alt+Down from a direct message jumped to the list's top: the open row was looked for as `c:<id>`, a person's row is walked as `d:<id>`. `sideStepFrom()` (`workspace-menu-branch.md`).
- A channel's row lost the keyboard's focus at every redraw: it had no `data-ws-side-key`. Now `c:<id>` (`workspace-menu-rows.md`).
- A cut channel or group name could not be read: no tooltip on a channel's row, the group's heading said only "Collapse group" (`workspace-menu-rows.md`).
- Unread, direct messages off: "Chats" stood bare over nothing (`workspace-menu-chats.md`).
- Join vanished on pointing at a channel not joined, so a mouse could not click it (`workspace-menu-rows.md`).
- Tests: `tests/workspace_side_unread_test.php`, `tests/workspace_side_test.php`, `tests/workspace_side_chats_test.php`.

## What read clean?
- The branch's cut at five, "{n} more discussions" / "Show less", the open discussion never hidden, the fold and its shut sum, a discussion read on opening, the Unread count against the rows Unread draws, the empty group's line, the Channels "+" menu at both widths, the talks-only search ("Nobody found."), "Site visitors" with a conversation, a discussion of a private channel the reader cannot read (left out by `ws_threads_for()`), the list on the dashboard (rows navigate, no Join).

## What was left?
- Channels shut while a discussion is open shows the open channel with its whole branch, not the open discussion alone; the "Mark all as read" count waits for the architect.

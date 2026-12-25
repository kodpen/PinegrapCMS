---
name: workspace-channel-window
description: A channel opened on an old message holds only that part of the conversation: has_newer, Later messages, the arrow to the newest page, sending from there, a screen asleep for days
---

## What does the screen hold after a jump to an old message?
- `ws_messages_window()` (messages.php): the 30 messages before and after it, joined to the newest one only when 200 (`WS_MESSAGES_SINCE_MAX`) or fewer lie between. Else `ws_channel_open` answers `has_newer` and the screen keeps `hasNewer`. A discussion opens the same way.
- While it is set, `ws_sync` is sent `window: 1` and brings no new message, only changes of the ones on the screen. The list's count shows what is unread beyond.

## How is the rest read?
- Later messages under the last line (`loadNewer()`): `ws_messages_after` with `after_id`, 50 at a time, the place kept, marked read as a look does unless Mark as unread holds the mark.
- The arrow (`drawJump()` keeps it at the end of a window too) calls `showNewest()`: `after_id` 0 gives the newest page, which takes the window's place.
- An earlier version (`era_id`) reads on to its own last message (`ws_messages_era_after()`, `ws_era_has_newer()`).
- Whatever is sent calls `sync(true)`, which goes to the newest page first when a window is open; a new way to post must call it too.

## What else sets it?
- A look that brings 200 messages with more behind them (a screen asleep for days) answers `has_newer`: the screen stops there and offers the two ways on.
- An answer of a look asked for another part (`lastId` changed meanwhile) is left unused.

## Why?
- Found on a channel of 20,000 messages (PR #18821): each look joined the next 200, some 400 KB, under the reader and counted them as new, and a message sent from there was not drawn until the whole year had been read.
- Tests: `tests/workspace_channel_long_test.php`.

Related: docs/memory/workspace/workspace-channel-new-line.md, docs/memory/workspace/workspace-file-groups.md

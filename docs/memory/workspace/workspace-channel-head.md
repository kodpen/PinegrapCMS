---
name: workspace-channel-head
description: The channel header in one line (C1 of workspace-channel-screen.md, tour #6281, #13399): name and tags, people, New task, search, info, calls, tour, menu; no card; a phone keeps back, name, ⋯
---

## What is in the line?
- `drawCenter()` (workspace.js): `channelsToggle()`, `.ws-head-title` = the `h2` (tile and `.ws-head-name`, the purpose as its tooltip) and `.ws-head-tags` (the status pill, the department badge, the customer or contact from `customerNode()`), cut with an ellipsis before they push the tools away.
- `.ws-head-actions` = the closed-share notice and the share mark while something is shared (`share-links-channel-sharing.md`), people (`.ws-head-faces`), "New task" (a quiet pill, `bi-plus-lg`), search, channel info, the call buttons where shown, the workspace's tour (`[data-ws-tour]`, where `app.tourReady()`; `app.startTour()` opens Tools and plays it; the tour's last step points here), the menu.
- The purpose line under the name is gone: the purpose is in the channel's info.

## How does the head look? (#13399)
- `.ws-channel-card` (head, bars, tabs) has no fill, line, shadow or wash of the channel's colour; it stands on the conversation's surface. A head icon button is `--pg-icon-button-round` with `--pg-quiet` at rest.
- The channel's colour (`--ws-ch` on the card and the side row) in three tones: the round tile `--pg-tint-from` (its sign 75 % toward `--pg-fg-emphasis`), the chosen tab `--pg-tint-to` with an inset line at `--pg-tint-line`, the chosen side row `--pg-tint-select`, no line. No colour chosen: all gray. No Workspace violet on them.
- On a phone the way back (`.ws-channels-toggle`) is the quiet pill, text `--pg-fg-body`.
- Owner (2026-12-05): `workflow/decisions-made-workspace-57.md`; drawing `workspace-channel-drawing.md`. Tests: `tests/workspace_rounder_head_test.php`, `tests/workspace_channel_look_test.php`.

## When is the line narrow?
- `.ws-head-channel` is a size container: under 40rem (a phone, or the discussion panel open beside it) `.ws-head-wide` (people, search, info, new task) and every tag but the status pill hide, the pill shows its icon only (`.ws-status-text`, `workspace_status.js`), and the menu's first items, `.ws-head-narrow` (channel info, members, search in this channel, Sharing while shown, the tour), show; the menu is drawn inside the header, so the query reaches it.
- A new task is the Tasks tab's button and the / command: a channel-menu item never creates another record (`tests/workspace_channel_menu_test.php`, the workspace key rule).
- The one-line layout is the channel's alone (`.ws-head-title.ws-head-row`): a discussion's header keeps its name over a line of context, the name cut with an ellipsis; the header of Today holds its name alone, the day standing over its greeting (`workspace-today-page.md`). The first version laid every `.ws-head-title` out in a row, which put a discussion's long title over its people and the overview's date beside its name (#3922).

## What do search and info open?
- Search: `searchChannel()` calls `PGWsPalette.open({ scope: 'here' })`; `open(options)` in `workspace_palette.js` starts on the open channel's scope, any other call keeps the scope the person left.
- Info: `showMembers()` opens the channel's info beside the conversation (workspace-channel-panels.md). A member's line no longer ends in " · " when they have no title.

## Why?
- Owner (2026-10-31, `workflow/decisions-made-workspace-5.md`): the drawn design, and on a phone a header of one short line so the messages keep the height.
- Owner (2026-11-03, `workflow/decisions-made-workspace-6.md`): the tour introduces this screen, so it is played from its top right (on a phone from the ⋯ menu), no longer from the head of the menu's Workspace list.

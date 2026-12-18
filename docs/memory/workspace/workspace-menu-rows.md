---
name: workspace-menu-rows
description: The Workspace list's rows (#11079, board L3): 30 px rows, the notices count in the accent, unread quiet, the sums on folds, muted dot, draft pencil, pin and "⋯" on pointing, "⋯" always on touch
---

## How is a channel row drawn?
- `channelLink()` in `assets/js/workspace_side.js`: 30 px high (a little less in the compact density, through `--ws-row-y`), the tile, the name, then `.ws-side-marks` at the end. The CSS sits on `.ws-menu-side` (not the id), so the Design examples pattern "Workspace list row" draws it too.
- The tile is `channelIcon()`: the look's `.pg-icon-tile` at 18 px (`.ws-side-ch-tile`) with `--pg-tone: var(--ws-ch)`, holding `#`, the lock or the channel's own icon and its corner mark. Its icon keeps the ink pulled 75% toward the text colour, 3:1 on every palette colour in both themes (`tests/panel_contrast_test.php`).
- The open row: `--pg-quiet` fill and a 2 px `--pg-accent` line at its left. Pointing: `--pg-hover`.
- The API counts the same `notices` (`workspace-api-own-marks.md`).

## Which marks stand at a row's end?
- Unread: the name at weight 650 and the count in the quiet pill (`--pg-quiet`, `--pg-fg-2`). Notifications: the row's `notices` (`notice_places.php`) in `--pg-accent` with `--pg-on-accent-fill` (4.5:1 in both themes), read out as "N notification(s)" (`side_notices`). The notices when there are any, else the unread count. `mentions` stays in the data; the list no longer reads it.
- Muted (`notify` none, `.ws-side-muted`): the name and tile in the third ink, a struck bell, a grey dot for unread instead of the count; a notice still shows its accent pill.
- A discussion's row in its channel's branch: its `notices` in the accent, else its unread count (`workspace-menu-branch.md`).

## What does a fold carry?
- A place out of sight carries what is under it (`sideSum()`, `foldBadge()`, `tests/workspace_side_unread_test.php`): the sum of `notices` in the accent, else the quiet unread sum of the joined, not muted rows. Counts above 99 read "99+".
- A shut group: its channels and subgroups' channels with their branches' discussions (pinned ones are drawn above). The shut Channels heading: every channel, joined or not, and every followed discussion. "N channels you could join" shut: the channels behind it, before its chevron. A shut branch: on its channel's row (`workspace-menu-branch.md`).
- A draft kept for the channel or a discussion: a pencil, read through `window.PGWsDraft` (`workspace-unsent-draft.md`) with `ws_side_payload()['draft']` (`site` = the panel's api.php, as `CFG.api_url`; `me` = the reader). A `storage` event from another tab redraws the list.

## What does pointing show?
- Where the screen hands in `pin` or `channelMenu` (the channel screen), the row gets `.ws-side-has-tools`: pointing hides the marks and shows the pin and "⋯" (`ws-side-row-tools`). A pinned row's pin no longer stands there all the time. Both are aria-hidden shortcuts (`workspace-nested-controls.md`).
- A person's row in "Chats" gets the same class and a lone "⋯" (Voice call, Video call) where `hooks.directMenu()` offers a call.
- On a touch screen the "⋯" always shows: `workspace-menu-row-touch.md`.

## Where are the channels not joined?
- Those in no group wait behind one row "N channels you could join" (`.ws-side-join`, word `side_join`); open or shut is the person's (`ws-side-open`, key `join`). Shut, the open channel still shows. Inside a group they stay dimmed in place.
- On the channel screen each carries Join (`hooks.joinChannel`), kept on pointing (`channel-list-hunt.md`); elsewhere the row only opens it.

## What else changed with the rows?
- Section headings (`sectionToggle()`): the name as written, 12 px, third ink; the chevron shows on pointing, on focus and while closed; Channels and Chats end in a "+" (`workspace-menu-chats.md`).
- The pinned part ends in a hairline if more follows.

Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/workspace-menu-unread.md, docs/memory/workspace/workspace-menu-branch.md

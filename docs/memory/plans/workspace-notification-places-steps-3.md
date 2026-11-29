---
name: workspace-notification-places-steps-3
description: Plan workspace-notification-places, NP3: how the list is put together without the "Notifications" row: the accent count as notices, folded places, the Unread filter, the menu's count
---

## Where is the plan?
- `workspace-notification-places.md`. The list is `assets/js/workspace_side.js` (a bundled script: edited in its source), its words `ws_side_js_strings()` in `includes/workspace/nav.php`, the channel screen `assets/js/workspace.js`. Boards N2 and N3 of `workspace/workspace-notification-places-drawing.md`.

## NP3: how is the list put together?
- Top to bottom as today without one row: the head, the search field, "All" and "Unread", Today, then the Channels heading. Nothing stands between Today and Channels.
- A channel's row (`channelLink()`): the accent count (`countBadge(n, true)`) is the row's `notices`; with none, the quiet unread count as today. A muted channel shows the accent count when it has `notices`, else its grey dot.
- A discussion's row under "My discussions": the accent count is its `notices`; with none, its unread count as today.
- A folded group's row and the Channels heading while shut (`channelsBadge()`): the sum of `notices` under it in the accent, else the unread sum as today.
- "N channels you could join" while shut: the accent sum of `notices` of the channels behind it, before its chevron; open, each of those rows carries its own.
- "My discussions" while shut, and its "more" button while discussions stand behind it: the accent sum of the `notices` not in sight.
- The accent count's accessible name: a new word "{var:1} notification(s)" on the row's link; the old `side_notify` and `side_notify_unread` go.
- No new part: the row, the two counts and the heading are the Design examples pattern "Workspace list row".

## NP3: what else follows the count?
- `sideUnread()`: a row with `notices` above zero is new, joined or not, muted or not, a discussion too. The Unread segment's number and "Everything is read" follow it; under Unread a channel not joined that holds a notice is listed in place.
- "Mark N channels as read?" counts the rows that hold something unread or a notice.
- The menu row's badge: `paintRowBadge()` gets the payload's `notices`; `fn/output.php` 5003 prints `ws_notice_count()`. The hover sentence `side_row_new` keeps its words.
- On the channel screen a channel or a discussion opened in place has its `notices` set to 0 at once and the sum lowered by it, as its `unread` is today; the next sync brings the server's figures (`BOOT.notices` in place of `BOOT.inbox`).

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-4.md, docs/memory/workspace/workspace-menu-rows.md

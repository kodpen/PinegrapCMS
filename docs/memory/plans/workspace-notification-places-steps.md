---
name: workspace-notification-places-steps
description: Plan workspace-notification-places, NP1: the notice counts by place on the server: the four functions, the pure part, where they are sent, the menu's bounded count, the cases and tests
---

## Where is the plan?
- `workspace-notification-places.md`. Files are under `includes/workspace/`: `notify.php` (the inbox), `channels.php` (`ws_channels_for()` 32, `ws_channel_mark_read()` 997), `threads.php` (`ws_threads_for()` 1429), `nav.php` (`ws_side_payload()` 287), `actions.php`.

## NP1: which functions?
- `ws_notice_lines($user_id)`: one grouped read, `channel_id` to count, of the reader's `ws_inbox` lines with `read_at = 0` and `channel_id > 0`.
- `ws_notice_places(array $lines, array $channels, array $threads, array $parents)`, pure: gives `channels` (id to count), `threads` (id to count) and `sum`. A line's channel that is a row of `$channels` counts there; one that is a row of `$threads` counts there; one that `$parents` (discussion id to parent id) leads to a row of `$channels` counts on that parent; any other is left out. `sum` is the total of what was placed, nothing else.
- `ws_notice_apply($viewer, array $channels, array $threads)`: reads the lines, reads the parents of the ids that are in neither list (one query, only when there are such ids), and gives back both lists with `notices` on every row (0 when none) and the sum.
- `ws_notice_count($user_id)`, static cache as `ws_inbox_unread_count()`: one `COUNT(*)` for a page that draws no list. It counts a line whose channel, or for a discussion its parent, is not archived, is not a mailbox room, and is public or has the reader as a member. `ws_ready()` false gives 0.
- Where they live and their names inside are the worker's call; a new file gets the Pinegrap header and the gate constant.

## NP1: where are they sent?
- `ws_side_payload()`: `channels` and `threads` come through `ws_notice_apply()`; a new key `notices` holds the sum. `inbox` and each row's `mentions` stay until NP3.
- `actions.php`: the bootstrap answer (2165) and the sync answer (2464) carry `notices` wherever they carry `inbox`, and their channel and discussion rows carry `notices`. The `lean` bootstrap gives `null` as it does for `inbox`.
- `fn/output.php` 5003 (the menu row's badge) is not touched in NP1.

## NP1: where does it break, and which test?
- A discussion the reader is no member of (a mention inside it): its parent's row. A discussion whose parent is archived or a mailbox room: left out. A private channel the reader left: `ws_inbox_reach_lost()` already read its lines.
- A channel not joined but public: its row is in `ws_channels_for()`, so it counts.
- Red first, in `tests/workspace_notice_places_test.php`: each case above, `sum` equal to the total of both maps, an empty input, ids given as strings. In `tests/workspace_side_test.php`: the payload's new keys and no new query in slot 23 outside the screen branch.

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-2.md

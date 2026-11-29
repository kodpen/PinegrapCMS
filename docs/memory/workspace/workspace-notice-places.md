---
name: workspace-notice-places
description: Where a Workspace notification is counted in the main menu's list: ws_notice_lines/places/apply/count, the `notices` key on channel and discussion rows and the payload's sum
---

## Which functions count notifications by place?
- `includes/workspace/notice_places.php` (loaded by `bootstrap.php`). `ws_notice_lines($user_id)`: one grouped read of the reader's `ws_inbox` lines with `read_at = 0` and `channel_id > 0`, channel id to count.
- `ws_notice_places($lines, $channels, $threads, $parents)` is pure: a line of a channel row counts there, of a discussion row there, of a discussion the list does not draw on its parent's row (via `$parents`); any other line is left out. `sum` is only what was placed.
- `ws_notice_apply($viewer, $channels, $threads)` puts `notices` on every row (0 when none) and gives the sum; it reads `ws_threads` parents in one query, only for ids in neither list.
- `ws_notice_count($user_id)` (static cache): one `COUNT(*)` for a page that draws no list. A line counts when its channel, or a discussion's parent, is not archived, not a mailbox room, and public or has the reader as a member: the rule of `ws_channels_for()`.

## Where is `notices` sent?
- `ws_side_payload()`: `notices` is the sum; `channels` and `threads` rows carry `notices`. `ws_bootstrap` and the `ws_sync` answer carry the same where they carry `inbox`; a `lean` bootstrap gives `null`.
- `inbox` and each row's `mentions` stay until the list draws `notices` (plan `workspace-notification-places`, NP3). The bell's `ws_inbox_unread_count()` is unchanged.

## Which edge cases differ?
- A discussion listed in "My discussions" counts on its own row in the list; `ws_notice_count()` checks only its parent. They differ only for a listed discussion whose parent the list does not draw (a mailbox room's discussion, a private channel staff read for inspection).
- `tests/workspace_mail_room_hidden_test.php` lists `ws_notice_count` as a `ws_channels` reader that leaves the room out.

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/workspace/workspace-menu-list.md

---
name: channel-mark-unread
description: "Mark as unread" on a Workspace message: the person's read mark moved back to the message before, the open channel holding it, POST /workspace/channels/{id}/unread, where it is offered and refused
---

## What does it do?
- A message's menu has "Mark as unread" under "More ›" (`message-menu-groups.md`); a direct message's menu, whose More holds nothing else, shows it in More's place. Built in 2026.11.0 by #15853.
- It sets the person's own `ws_channel_members.last_read_id` to the message before the chosen one, so that message and every one after it count as unread. Unlike `ws_channel_mark_read()`, which only moves forward, the mark goes back.
- Nobody else's mark, no notification and no read receipt changes. A mark moved back counts unread what was unread before it was read; one's own lines are never counted, so on one's own last message no count shows it.

## Where is it offered?
- `unreadOffered()` in `assets/js/workspace.js`: any message but a system line or a deleted one, to a person who has joined the channel, the discussion or the direct message.
- Not to a reader of a public channel who has not joined (no mark to move), not in an earlier version, not in a talk with an assistant. The guest's page has none.

## How does the screen hold the mark?
- `markUnread()` calls the panel action `ws_channel_unread`; the "New" line is drawn over the marked message at once and the scroll stays. The list's row shows the count from the sync asked right after, and Unread keeps the row.
- The open channel then holds the mark (`heldUnread`): `ws_sync` is asked with `read: 0`, and a jump to a message of the same channel opens it with `keep_unread` (the server reads nothing). Opening another channel, coming back, or writing in it (`ws_send` reads it) lets the mark go.
- The discussion panel keeps its own `readMark` (0 on load, set only by Mark as unread). Before #15853 it inherited the channel's and could draw a stray "New" line.

## What does the server check?
- `ws_channel_unread_mark()` (pure, `includes/workspace/channels.php`): a talk with an assistant, a mailbox's room or a system line "Messages here cannot be marked as unread."; not in the channel "Only the people in a channel keep a read mark in it."; a message of another channel or of an earlier version (at or under `ws_channel_floor()`) "That message could not be found.".
- A channel, a discussion, a direct message and a guest's room keep a mark. `ws_channel_unread_check()` is shared by the panel and the API; `ws_channel_mark_unread()` writes. The action is classed `message` in `ws_direct_action_classes()`.

## What does the Site API offer?
- `POST /workspace/channels/{id}/unread` (`workspace.channels.unread`, `workspace:write`, body `message_id`, `dry_run`; `ws_api_channels_unread()`), returning `WorkspaceChannel`. The id may be a discussion's or a direct message's.
- A device session only (`ws_api_person_only()`): an application key gets 403, since an integration marking a channel unread is not its person doing it. 409 `not_member`; 422 for a system line or an earlier version. `POST /workspace/channels/{id}/read` moves the mark forward again.

Tests: tests/workspace_mark_unread_test.php, tests/workspace_message_bar_test.php, tests/workspace_notice_thread_rows_test.php.

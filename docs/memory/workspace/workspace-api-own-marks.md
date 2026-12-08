---
name: workspace-api-own-marks
description: The person's own small reads and writes in the Workspace API (GO6): Mark all as read, notices and tool_notices, My highlights, Remove preview, the writes of My meeting link; all 'mcp' => false
module: booking_link_screen
---

## Which routes are there?
- `POST /workspace/channels/read-all` (`api_read_all.php`): `ws_read_all()`, answers `marked`.
- `GET /workspace/highlights/mine` (`api_highlights.php`): `ws_highlights_mine()` as `highlights`, `counts` (every, all, me), `more`, `next_after` (sent back as `after`); `scope` all or me.
- `POST /workspace/messages/{id}/link-preview/delete` (`api_link_preview.php`): `ws_link_preview_remove()`; 403 for anybody but the writer, 422 in an earlier version (`ws_api_message_or_404()`). `link_preview.can_remove` on a message says who may.
- `POST /workspace/meeting-link/meeting-url`, `POST /workspace/meeting-link/short` (name), `POST /workspace/meeting-link/short/delete` (`api_meeting_link.php`), each answering the link as `GET /workspace/meeting-link` gives it.

## Who may call them?
- The person's own team devices session only (`ws_api_own_words_only()`), every route `'mcp' => false`. My highlights is a read but holds For me rows, which reach nobody else. Every write is rehearsable.

## Where do the notification counts come from?
- `notices` on `WorkspaceChannel` (list and single channel, `ws_api_channels_noticed()`) and on the sync's discussions, placed by `ws_notice_apply()` as the Workspace list places them. The sync's `threads` then also holds a discussion the person is not in while its notice waits, as the list draws one.
- `tool_notices` in `GET /workspace/sync`: the tools dock's cells (tasks, calendar, my_calendar, notes, wtables, flows), null for a cell not offered; for the person's own session only, null for any other caller.

## How do the meeting link writes avoid a second copy?
- The screen and the routes save through `pg_booking_link_short_save()` and `pg_booking_link_short_remove()` (`includes/fn/booking_link_screen.php`) and `pg_booking_link_meeting_url_save()`. The name is read by `pg_short_link_name_check()`, which the short link form's `pg_short_link_form_validate_name()` now calls too.
- The route runs the save inside `ws_api_as_owner()` for the Site Log name, refuses with 422 while the link offers nothing to book (the screen shows no card then), and points an old root-path row at the link's path before renaming it, as the screen does on opening.

Tests: `tests/workspace_api_own_marks_test.php`, `tests/workspace_api_meeting_link_test.php`, `tests/short_link_form_test.php`.

Related: docs/memory/workspace/workspace-menu-unread.md, docs/memory/workspace/workspace-message-highlights-mine.md, docs/memory/workspace/workspace-link-preview-card.md, docs/memory/workspace/workspace-meeting-link-screen.md, docs/memory/workspace/workspace-api-callers.md

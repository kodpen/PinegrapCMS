---
name: channel-status-hunt
description: Bug hunt of a channel's status updates and check-ins (2026-12-08): the check-in card's can_answer in an earlier version of a cleared conversation, what read clean, what was left
---

## What was the area?
- `includes/workspace/status.php`, its twin `assets/js/workspace_status.js`, `tests/workspace_status_test.php`; read only: `channels.php`, `messages.php`, `open_items.php` and the API routes in `api_threads.php`.

## What did it fix?
- A check-in in an earlier version of a cleared conversation said it could be answered: `ws_status_cards_map()` gave `can_answer` true to anybody who may post in the channel, so `POST /workspace/channels/{id}/checkins` and `…/checkins/{id}/answer` returned `can_answer: true` on a check-in whose answer `ws_checkin_answer_check()` refuses ("This message is in an earlier version of the conversation…"). The panel hid the box only through `message.past`.
- Now `ws_checkin_can_answer()` (pure) also needs the check-in's message above `ws_channel_floor()`, as polls give `can_vote` false there (`workspace/workspace-polls-api.md`). Test: `tests/workspace_status_test.php`.

## What was found and left to another PR?
- The open items line kept a check-in "running" for its week while a member whose account is gone had not answered, though the card no longer waits for them: fixed in PR #14466 (`ws_open_items_checkin_waiting()`), which held `open_items.php`.

## What read clean?
- The status update: the state is checked against `ws_status_healths()` before the message is sent; the bold first line is built in `ws_status_post_check()`, shared by the panel, /update and the API's dry run; the header shows the newest update whose message is not deleted.
- The figures: overdue as `ws_task_is_overdue()` counts it (due date before today), stale by `GREATEST(updated_at, created_at)` (both NOT NULL), decisions of the week, approvals still waiting as the open-items line reads them; `lang()` fills a task title in one `strtr()` pass, so a title holding `{var:2}` stays as typed.
- The check-in: question one line, at most 255 characters as the column; the empty question gets the usual one in the panel and the API; an empty answer takes the answer back; a discussion refuses both.
- The JavaScript twin: every `t()` key is in `ws_status_js_strings()` with its argument count.

## What was not changed, and why?
- The channel's header still shows the newest status update after its conversation is cleared, and its click opens the earlier version: how the work stands does not end with a clear, and nothing in memory says otherwise.
- The draft names a task both as overdue and as untouched when it is both, and the card waits for members who joined after the check-in was asked: both read as the figures and the channel's people are, not as a wrong result.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-command-approval-update-checkin.md, docs/memory/workspace/channel-open-items-line.md

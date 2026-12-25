---
name: read-receipt-ask-again
description: Read receipts in the Workspace after a message is edited ("before the change" in the Who has read it list, the Ask again button) and the reminder of somebody who joined the channel later
---

## What happens to "I have read it" when the message is edited?
- Nothing by itself: the receipt stays and counts. In the Who has read it drawer a receipt older than the last edit (`ws_acks.acked_at` < `ws_messages.edited_at`) is marked "before the change". Which words changed is not said.
- Architect (2026-12-24): the writer gets one button, Ask again, for both cases (read before the change, not read at all), and it never happens by itself: a small correction must not ring the whole channel, and a changed rule must be readable a second time.

## What does Ask again do?
- `ws_ack_again()` (acks.php): the receipts from before the change are dropped, and everybody without a receipt gets one inbox line (a late joiner only within 14 days: read-receipt-late-joiner.md), in place of an unread one of the same message. Receipts given after the change stay. The person who pressed is not told.
- The writer and staff see it, as they may ask in the first place (`ws_ack_can_request()`); the button carries how many people it would tell, and with nobody left to tell there is no button.
- Two presses at once tell people once: the press claims `ws_ack_requests.reminded_at`, as a reminder run does.

## And through the Site API?
- `POST /workspace/messages/{id}/ack-request` with `again: true` is the same press (`ws_ack_again_check()`, then `ws_ack_again()`): 409 when nobody asked yet or nobody is left to ask, 422 with `on: false`; a dry run names the people in `detail.user_ids`. The readers route marks each receipt with `before_change`.

## Who is reminded, and when?
- Architect (2026-12-24): each person once, a day after the request or a day after joining the channel, whichever is later (`ws_channel_members.joined_at`); who joined later, only of a request of the last 14 days. Before, the reminder ran once per message: who joined later counted in the total, was never reminded, and the request could not become complete.
- After Ask again those who were told are not reminded another time; who joins after it is, within those 14 days.

## How is "once" kept without a column of its own?
- `ws_ack_requests.reminded_at` is the moment up to which the request was looked at. A run takes those whose day ended after it and moves it in one conditional UPDATE (`... AND reminded_at = <the value read>`): two runs at once tell nobody twice. `ws_scheduled_run()` is started by open screens too, so the job's lock alone would not do.
- Somebody who leaves and joins again has a new `joined_at`: their `ack_reminder` line in `ws_inbox`, written since the request, says they were told. Such a line is marked read, never purged by age; it goes only with its message (`ws_inbox_delete()`).

Related: docs/memory/workspace/read-receipt-late-joiner.md, docs/memory/workspace/acks-everyone-hint-hunt.md, docs/memory/workspace/office-inner-site-hunt.md, docs/memory/api/workspace-api-message-people.md

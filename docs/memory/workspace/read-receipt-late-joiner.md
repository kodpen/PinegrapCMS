---
name: read-receipt-late-joiner
description: Read receipts in the Workspace: who joined a channel after the request and never answered is reminded only of requests of the last 14 days (WS_ACK_LATE_DAYS), by the reminder, Ask again and the API
---

## Which old requests is somebody who joins a channel later reminded of?
- Architect (2026-12-24): only of requests asked in the last 14 days, counted from the moment the request was asked to the moment of the reminder. An older one stays readable and can be answered on its message; neither the scheduled reminder nor Ask again tells them of it.
- Why: the reminder of late joiners looked at every open request of the channel, so a new colleague in a channel with thirty old requests got thirty lines, twenty a run, about matters long over (#19970).
- Architect (2026-12-24): the 14 days are for somebody who never answered. Who said "I have read it" once is a reader of that message and is asked again when its text changes and Ask again is pressed, whenever they joined.
- Known limit: that press drops the old receipt and nothing else records the answer, so a late joiner who does not answer again is `late` at the next press when the request is over 14 days old. Keeping it would need a mark in `ws_acks` that every reader of the table knows.

## Where is it decided?
- `ws_ack_ask_state()` in `includes/workspace/acks.php`, a pure function: `read`, `late` or `ask`. The scheduled reminder, Ask again, its count and the list of readers go by it.
- `WS_ACK_LATE_DAYS` beside it is the only place of the figure. The twenty requests a run of `ws_acks_run()` are a separate limit and stay.

## Who counts as a late joiner?
- Whoever's `ws_channel_members.joined_at` is after `ws_ack_requests.requested_at`.
- Somebody who left and came back has a new `joined_at`, so they are one. A receipt they gave before still counts, and the scheduled reminder does not repeat a line they already got.
- A member brought in by their department joined when it brought them in (`ws_group_sync_channel()`); who was a member already keeps their date.
- Guests and applications are not in `ws_channel_members`: they are neither counted nor reminded.

## What does the screen show?
- Ask again carries the number of people it would tell, the one who presses left out; with nobody to tell there is no button. The Who has read it drawer still lists late joiners under Not yet, marked "joined later" when the request is too old for them.

## And the Site API?
- `workspace.messages.ack_request` with `again` follows the same rule; when only late joiners are left it answers 409 with that reason. `workspace.messages.readers` gives the ids of the late ones in `ack.joined_later`, a part of `unread`.

## Where does the rule not reach?
- Polls: `ws_poll_ask_again()` posts one new message and reminds nobody of old ones, so there is no such flood.
- The Today page's list of messages waiting for a read receipt still holds the older requests: it tells nobody anything, it is where they are found.

Related: docs/memory/workspace/read-receipt-ask-again.md, docs/memory/api/workspace-api-message-people.md

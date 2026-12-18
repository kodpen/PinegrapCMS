---
name: calls-notification
description: A Workspace call's notification (#15825): the `call` inbox line for the person a call rings, sent to their devices at once, its words while it rings and once missed, read on Accept or Decline
---

## When is a call line written?
- Owner (2026-12-16): a call must reach the person's phone and screen wherever they are (`workflow/decisions-made-workspace-74.md`).
- When a call starts in a conversation of two (not a guest room), `ws_call_start()` calls `ws_call_notice_send()` (`includes/workspace/call_notice.php`): one `ws_inbox` line of kind `call` through `ws_notify()` for each member `ws_call_rings()` rings (`ws_call_notice_to()`, pure): the channel, the "started a call" line as `message_id`, the caller as `actor_id`.
- No table or column: the call is found again as the channel's last call started at or before the line (`ws_call_notice_call()`).
- The channel's notification level is not asked. The push goes at once, with no chat wait even while the Workspace is open; quiet hours hold it as every line.

## What does it say?
- Read from the call's state when drawn (`ws_call_notice_state()`, `ws_call_notice_words()`, pure): ringing "{name} is calling you" / "Voice call" or "Video call"; missed "{name} called you" / "Missed voice call" or "Missed video call"; answered (the person was ever in the call) "{name} called you" / "Voice call".
- A declined call reads as missed: nothing tells a decline from a missed ring without storing it.
- Inbox, bell and device banner all go through `ws_inbox_describe()`; the row opens the conversation. The bell keeps the whole sentence (no short form in `ws_bell_title()`).
- `GET /workspace/inbox` gives `call_state`: ringing, missed or answered, null for other kinds.
- A missed line offers "Call back" in the inbox and the bell (`calls-call-back.md`).

## When is it read?
- On Accept (`ws_call_join()`) or Decline (`ws_call_decline()`), on any device: `ws_call_notice_read()`, the bell follows and a queued banner is dropped.
- Opening the conversation does not read it (`ws_channel_notices_condition()` leaves `kind = 'call'` out), so a missed call stays unread until read in the inbox or the bell.
- With calls switched off the line is not shown (`ws_inbox_row_visible()`).

## How fast does the push go?
- A wake-up whose due lines include a `call` line goes with `Urgency: high`, every other with `normal` (`pg_push_urgency()`, pure; `pg_push_queue_ws_kinds()` reads the kinds in `pg_push_queue_run()`). Android holds a normal push to a dozing phone until its next maintenance window, past the 45 s ring; RFC 8030 names an incoming call as the high case (#16143).
- A team device's native row gets the same header at the broker; whether the broker passes it on was not checked.

## What was read for #16143?
- Symptom: an Android phone got a message's banner but never a call's (2026-12-18). Read step by step, each pure step tested in `tests/workspace_call_push_test.php`: `ws_call_notice_to()` with the row as strings tells the other of two; no quiet hours set means no wait; the bell's ladder lets `call` through; `ws_inbox_row_visible()` keeps a call line while calls are on. No fault was found in the server's road besides the urgency.
- Not tried on a real phone (Android Chrome, the Workspace open and closed, locked and unlocked): whether the push reaches the worker (chrome://serviceworker-internals, the push event), what `push_pending` answers (`call: true` row first), and whether a banner shows. If it still does not, look there first.

## Tests?
- `tests/workspace_call_notice_test.php`, `tests/workspace_call_push_test.php`. Not run: a real phone woken by the push.

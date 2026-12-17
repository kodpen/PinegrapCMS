---
name: calls-call-back
description: Call back and Call again on a missed or declined Workspace call (#15955), the line tied to its call by ws_refs, Voice call and Video call on a person's card, People and the Direct messages list
---

## What does a missed or declined call offer?
- Owner (2026-12-16): one of the eleven call comforts (`workflow/decisions-made-workspace-75.md`, `calls-comforts.md`), built by #15955.
- The conversation's missed or declined line (`calls-lines.md`) carries a small filled button: "Call back" for the person who was called, "Call them again" for the caller (the English key "Call again" is the queue desk's, Turkish "Yeniden çağır"). Both start a call of the same kind in that conversation.
- The bell's row and the Workspace inbox's row of a missed `call` line (`calls-notification.md`) carry a filled "Call back"; the bell's is the row's one button and reads the row before it opens.

## How is a line tied to its call?
- No column: `ws_call_line_post_ended()` writes a `ws_refs` row on a missed or declined line (source `message`, `ref_type` `call_line`, `WS_CALL_LINE_REF`, `ref_id` the call). Deleting the line deletes it with the message's refs.
- `ws_call_back_lines_map()` (messages.php's `$extra['call_backs']`) reads them for a page of messages: one query of `ws_refs`, one of `ws_calls`, none while calls are off. The payload's `call_back` is `{kind, again}` or null; null on a deleted line and for a reader who may not write there (`ws_call_back_offer()`, pure).
- Lines written before #15955 have no ref and offer nothing.

## How does a button start the call?
- One door: the address `?channel=N&call=voice|video` (or `?direct=N&call=…`, which workspace.php keeps through its redirect, `ws_call_address_kind()`). workspace.js hands it to `PGWsCalls.ask()` and takes it out of the address.
- `ask()` (workspace_calls.js) starts at once where that conversation's head is drawn, else keeps it 30 s (`PENDING_HOLD`, `pendingFor()` pure) for `headButtons()`, which starts it once the head is in the page. Where the head offers no start (calls off, may not write, a call already on: Join shows) it is dropped.
- On the channel screen the line, the inbox and the "⋯" open the conversation in place (`callIn()`); the bell, a card and People go by address (`callPerson()`), as Message does, making the direct message where none exists.
- The bell's address comes from `ws_call_notice_back_url()` (pure): only once missed, through `ws_bell_describe()` → `pg_notification_display()` → the row's `call_back`. Its word is in output.php's `$translate` list: without it the bell's `pgLang()` reads the English.

## Where do Voice call and Video call sit for a person?
- As the head's two `pg-icon-button`s (`personCallTools()`): on a person's card beside Message (only where Message shows: not oneself, not in the direct message with them), on each row of Channel info's People and of a discussion's "People in the discussion", and in a "⋯" on a Direct messages row (shown on hover, as the channel rows' "⋯"; `hooks.directMenu()`), which a touch screen does not show: the card and People are the doors there.
- Only where the head would show them (`personCalls()`, pure): calls on, direct messages on, not oneself, not a guest, an agent, an application, someone gone from the team, or a direct message that became read-only.

## Tests?
- `tests/workspace_call_back_test.php`: the offer, the tie, the bell's address, the address kind, the wiring, `personCalls()` and `pendingFor()` under node.
- Screen check on a sandbox with two accounts (the PR's "Screen check"); a real call's media is not run there.

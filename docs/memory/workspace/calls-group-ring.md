---
name: calls-group-ring
description: A group's Workspace call (#15917): the `call` line each member gets when it starts, its words started/ended, read on join or opening the channel; the silent card with Join on every screen
---

## What is told when a call starts in a group?
- Owner (2026-12-16, poll of message 2946): "Bildirim gitsin, zil çalmasın": a group's call notifies, it never rings (`workflow/decisions-made-workspace-74.md`, `calls-ring-everywhere.md`).
- A channel of three people or more (`ws_channel_members` rows): `ws_call_notice_send()` writes each member but the starter one `ws_inbox` line of kind `call` (`ws_call_notice_group_to()`, pure), not where the member set the channel's notifications to "none". A guest room's call tells nobody.
- Sent as any line: `ws_notify()`'s `chat_wait` flag gives the chat's minute while the person has the Workspace open; quiet hours as every line.
- One line a call: joining writes none.

## What does the line say?
- "{name} started a voice call" / "{name} started a video call"; under it the channel's place name ("#team", "Direct message") while the call is on, "Ended" after (`ws_call_notice_words('started'|'ended', …)`). Nobody misses a group's call.
- State `started` / `ended` (`ws_call_notice_state()` with more than two people). `GET /workspace/inbox` gives them as `call_state`.
- Group or two is read from the channel's people now, not stored: a conversation of two that gained a third reads its old lines as a group's.

## When is it read?
- On Join (`ws_call_join()` → `ws_call_notice_read()`), and on opening the channel: `ws_channel_notices_read()` passes `$group` to `ws_channel_notices_condition()`, which then leaves call lines in. A conversation of two still reads its call line only on Accept or Decline.

## What is the card?
- `ws_call_rings_for()` hands the group's new calls among the rings with `group: true` and `channel` (`ws_call_group_card()`, pure: live, three people or more, not the starter, not in it, not full at `WS_CALL_MAX_MEMBERS`, within `WS_CALL_RING` 45 s; not where the member's notify is "none"). `ws_call_rings()` still rings nobody in a group.
- `assets/js/pg_call_ring.js` `groupCard()`: teal tile, the line's words, a close cross (`pg-icon-button`, top right), Join (`pg-button-fill`). No tones, no Decline. Join works as Accept: in place in the Workspace, else a new tab with the `pg_call_accept` mark (now carrying `group` and `channel`); the call window carries the channel's name.
- Shown once a call in a browser: the call id is kept under `localStorage` `pg_call_seen` (ten minutes, twenty at most) when the card shows. Not shown on the channel screen of that channel (`showing()` hook in workspace.js): its head has Join.
- Goes when closed, joined, the call ends or is full (the look stops carrying it), and after the 45 s (`ends_in`).

## Tests?
- `tests/workspace_call_notice_test.php` (group recipients, state, words, icon, read by opening, the card's rule), `tests/call_ring_card_test.php` (seen list, the group mark, the card's wiring).

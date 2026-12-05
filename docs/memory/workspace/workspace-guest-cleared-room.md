---
name: workspace-guest-cleared-room
description: A guest's requests on one message (file address, tick, reaction, vote, answer's quote) reach only the room's current conversation, after its clear floor, as the guest page lists it
---

## What does a guest reach after a room is cleared?
- Only messages after `ws_channels.era_floor` (`ws_guest_room_floor()`), the ones `ws_guest_messages()` lists. The earlier conversation stays for the team (`eras.php`), never for a guest.
- `ws_guest_check()` and `ws_guest_react()` hold their message to `ws_guest_message_reach_sql()` (room, after the floor, not deleted); `ws_guest_file_send()` does too and then asks `ws_guest_file_reached()` (the same rule, and a line the page lists); `ws_guest_vote()` holds the poll's message to `ws_guest_poll_reached()` (room, after the floor, not deleted).
- An answer's parent and the quote the page draws of it: `ws_guest_quote_reached()` (pure), the same rule and a line the page lists; before #13600 a guest sent an earlier conversation's id as parent and read its sender and first 120 characters.

## What did it fix?
- `workspace_guest.php?file=<message id>` streamed a file staff had put in the room before it was cleared: message ids are sequential, so a guest (or a guest shared into a team channel after its clear) read files the page never showed them. Ticks, reactions and votes on those messages were taken too. Test: `tests/workspace_guest_cleared_room_test.php`.

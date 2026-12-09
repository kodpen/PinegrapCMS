---
name: poll-message-arrival
description: A poll's or agent question's message reaches an open panel with its options box: ws_poll_create() stamps the message after the poll rows, the next ws_sync sends it again (#14664)
---

## Why could an agent question show only its sentence in the panel?
- `ws_poll_create()` writes the question's message first (`ws_poll_picture_send()` → `ws_message_send()`: mention notices, ring, webhooks, apps told) and the `ws_polls` and `ws_poll_options` rows after.
- A panel look (`ws_sync`) that ran in between read the message with `poll: null` and drew the sentence alone. Nothing stamped the message later, so no later look sent it again: the box came back only with a reload, while the open items line ("Agent question: … Waiting for you") already showed it.
- Seen in a channel shared with a guest by a read-only link (#14664); the window is in every channel. The guest page builds its own box (`guests.php`) and showed the options.

## What happens now?
- Once the poll and its options are kept, `ws_poll_create()` calls `ws_message_touch()` on the message (PR for #14664). The next look's changed list (`ws_channel_news()` → `ws_messages_touched()`, `touched_at >= since`) brings it with its poll and the panel redraws it with the box.
- `ws_sync` stamps `now` before it reads messages, so a touch made after that read is never older than the next look's `since`.
- Every poll goes through it: a person's poll, the `/poll` command, Ask again (`poll_again.php`), the API (`POST workspace/channels/{id}/polls`).

## Does a shared channel change the payload?
- No. `ws_message_payload()` takes `poll` from `ws_polls_map()` for every reader, and neither reads a channel's share or guests. Tests: `tests/workspace_poll_arrival_test.php`.

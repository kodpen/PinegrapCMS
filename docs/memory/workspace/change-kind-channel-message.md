---
name: change-kind-channel-message
description: The change kind channel_message: an assistant proposes a message or a forward in another channel and a person presses it, never at once; what the card says, who presses
---

## What is it for?
- Words or a message carried to people who may not read the place it was asked in (assistant-claude-wider-place.md). Where a guest reads the target the card is the only way.
- Architect (2026-12-27): it is pressed by a person every time, at no tier at once (`person_only`).

## How is it built?
- `ai_note_kinds.php`: fields `channel_id`, `text`, `message_id` (one message forwarded), one of the last two; the checks and the writers are the screen's own (`ws_message_send()`, `ws_forward_to_channel()`), and the message is the person's who pressed.
- The card shows the channel and the message as chips and says who will read it: everybody who reads that channel, or that somebody outside the team does (`ws_ai_nk_message_warning()`).

## Who presses it?
- As every proposal of an assistant: the person who asked, who may post in the channel (`ws_change_apply_check()`); a card of scheduled work waits for the person who set it.

## Why does a press never meet "You are sending messages too quickly"?
- What the site writes for a press, of every kind (the decision line, a channel note's card, a note as Word, a message), is not typed by the person: `ws_message_pressed()` is on while `ws_change_check()` and `ws_change_write()` run, and the decision lines carry `unattended`.
- So it neither meets the limit (`WS_MESSAGES_A_MINUTE`) nor counts towards it. Before, a card pressed after fast typing lost its decision line, and a note's card failed.
- A message the person writes meets the limit as ever.

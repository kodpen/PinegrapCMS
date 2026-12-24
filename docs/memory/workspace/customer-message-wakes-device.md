---
name: customer-message-wakes-device
description: When a customer's WhatsApp message and a guest's message wake a device: one wake an hour while a line is unread, not twice beside the conversation's holder; which roads wake a device
module: whatsapp_webhook
---

## Whom does a customer's WhatsApp message wake?
- The devices of whoever sees its bell row, but nobody by that row when the holder of its Workspace conversation is told of the same message (`mail_customer`).
- One wake an hour for each person while a line of the same sender is unread; read meanwhile, the next message wakes at once.

## When does a guest's message wake a device again?
- An hour or more after the last notice (`ws_inbox.created_at`) the unread line is sent again with `ws_inbox_send_again()`; inside the hour it stays one line and wakes nobody.

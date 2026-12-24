---
name: customer-message-wakes-device
description: When a customer's WhatsApp message outside a conversation and a guest's message wake a device: one wake an hour while a line is unread; which roads wake a device
module: whatsapp_webhook
---

## Whom does a customer's WhatsApp message wake?
- One that became a Workspace conversation: the holder, or the people of the box, by the conversation's own line (`mail-unheld-told.md`); it has no `whatsapp_message` bell row (`pg_whatsapp_inbox_in_conversation()`), nor has one over the hourly limit of its number.
- Any other (the Workspace off, no channel chosen, a sender without a number): the devices of whoever sees its bell row (`pg_whatsapp_inbox_wake()`), through `pg_push_enqueue_notification()` as an order or a comment; the general job sends it.
- A reaction, a corrected or deleted message and WhatsApp's own lines wake nobody (`pg_whatsapp_inbox_wakes()`). Delivery states and the shop's own messages from its phone (`smb_message_echoes`) write no bell row.
- A row that wakes nobody carries `notifications.send_to` = `PG_NOTICE_BELL_ONLY`: no other wake-up draws it (`pg_panel_push_switched_off()`), and it does not count for the hour below.
- The banner says who wrote and the words, as a comment's does.

## How often?
- Once an hour for each person (`PG_NOTICE_AGAIN_AFTER`, `includes/push.php`), counted from the notice, not the message, while a line of the same sender is unread. Read meanwhile, the next message wakes at once.
- WhatsApp has a bell row a message, so `pg_notice_wakes()` finds the last one that woke from the times of the unread rows. No column keeps it.

## When does a guest's message wake a device again?
- What a guest writes is one line until the room is read. An hour or more after its notice (`ws_inbox.created_at`) `ws_notify()` sends it again with `ws_inbox_send_again()`: it rises in the bell and wakes the devices once. The hour is asked in the UPDATE itself, so of messages in the same second one sends it.
- The line's text names how many of the guests' messages wait ("3 new messages: …", `ws_inbox_guest_waiting()`), from the member's read mark, to 99+.

## Which other roads wake a device?
- Yes: an order, a form, a comment, a product question or a fediverse reply (`create_notification()`), a return, a site chat message (its operator), an e-mail, SMS or WhatsApp message in a conversation (`mail-unheld-told.md`).
- No: Trendyol's questions are only read on a button (`commerce/trendyol-questions.md`). Messenger, Instagram and Telegram messages are not received.

## Why?
- Before, WhatsApp rang in the bell only though a customer can be answered freely for 24 hours only (#19191), and a guest who wrote again hours later woke nobody (#19193).

Tests: `tests/customer_message_wakes_device_test.php`. PR #19705, #19853.

Related: docs/memory/platform/whatsapp-webhook-events.md, docs/memory/workspace/workspace-push-delay.md, docs/memory/ui/device-notifications.md

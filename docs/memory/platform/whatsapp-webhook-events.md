---
name: whatsapp-webhook-events
description: whatsapp_webhook.php events (WA4, #9351): delivery states, template changes, a customer's message into whatsapp_inbox (11.0.198), its bell notice and customer-history line
module: whatsapp_webhook
---

## Where is a signed post read?
- `pg_whatsapp_webhook_receive()` (`includes/fn/whatsapp.php`) checks the call (`whatsapp-connection.md`), then hands the decoded body to `includes/fn/whatsapp_webhook.php`: `pg_whatsapp_webhook_events()` (pure) and `pg_whatsapp_webhook_apply()`. A signed post is answered 200 even when it is not JSON: a retry would not change it.
- Statuses and messages are read only from changes whose `metadata.phone_number_id` is the stored number; template changes are the account's. At most 500 events a post. Nothing is written on a demo site; a table the upgrade has not made is skipped.

## What does a delivery state do?
- By `wamid` to the `whatsapp_outbox` row; `pg_whatsapp_delivery_change()` (pure) only goes forward: sent < failed < delivered < read. `played` counts as read; a read message gets `delivered_at` too. A failure after delivered is ignored; a failure writes `error_code` and `last_error`, the row's `status` stays the queue's (`sent`).

## What does a template change do?
- `message_template_status_update` sets `status` (Meta's event) by `meta_id`; REINSTATED is written as APPROVED (`whatsapp-hunt.md`); the reason (with `other_info`'s description) is kept for REJECTED, PAUSED, DISABLED, FLAGGED, else cleared. DELETED removes the row. `template_category_update` sets `category`. Between refreshes only.

## What happens to a customer's message?
- `whatsapp_inbox` (step 11.0.198, approved in #9085): one row per wamid (`INSERT IGNORE` on the UNIQUE key, so Meta's second delivery is neither kept nor announced again). Kept only while the card's switch is on.
- Text: the text, a caption, a document's name, a button's or list item's title, a reaction's emoji, a place's name; cut at 4096. Media keeps Meta's media id and type only (not downloaded).
- Contact: the newest contact whose mobile phone is the number however typed (`pg_sms_number_variants()`, `pg_sms_number_sql()`), else the contact of the same WhatsApp user id's last message (a username without a number).
- Bell: action `whatsapp_message` (title the text, order_total the sender, form_id the row), role below 3; the user role needs the contacts right and the row's contact in one of its contact groups (`pg_notification_whatsapp_visible()`, `pg_contact_owner_sql()`), so an unmatched number is staff only; module Shop (`pg_notification_module()`); it opens the contact, else Contacts. It wakes devices: `workspace/customer-message-wakes-device.md`.
- History: source `whatsapp` of the Workspace customer history (`workspace-customer-history.md`), contacts right and a contact the reader may open (`ws_customer_history_whatsapp_contact()`; `customers:read` over the API), detail sender and text.
- A new text, tapped button or list item (`text`, `button`, `interactive`) that is a stop word alone (`pg_whatsapp_inbox_stops()`, `pg_sms_is_stop_word()`) from a number writes the SMS marketing refusal (`pg_sms_stop_refusal()`, owner #9286); a second delivery writes none.
- With the Workspace on and a channel named on the card it also becomes a conversation there (`workspace/mail-phone-conversations.md`).
- Kept two years (`pg_whatsapp_inbox_sweep()`, 1000 rows a run); a contact holder (merge, erase) and erased by number or contact as "WhatsApp messages received".

- A new wamid's message is announced as `whatsapp.received` after the bell notice (WA7, #9372): flows start on "A WhatsApp message arrived" and the API's webhooks get it (`workspace/workspace-flows-whatsapp-box.md`).

## How was it verified?
- `tests/whatsapp_webhook_test.php` (events, states, template changes, notice, bell, history, wiring), `privacy_erase_test.php`, `contact_holders_test.php`. Signed posts ran on a sandbox (#19705); no real Meta account.

Related: docs/memory/platform/whatsapp-connection.md, docs/memory/platform/whatsapp-outbox-queue.md, docs/memory/platform/whatsapp-cloud-api-webhooks.md

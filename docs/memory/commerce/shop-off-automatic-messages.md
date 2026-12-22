---
name: shop-off-automatic-messages
description: Shop off: Site Settings leaves the order, shipping, stock and cash on delivery events out of the SMS and WhatsApp messages cards and a save keeps their settings; the kept mark of WhatsApp
module: sms_messages, whatsapp_messages, messages_templates
---

## Which automatic messages are left out while the shop is off?
- SMS messages card (Site Settings › Communication) and the "SMS texts" card of Communication › Templates: Order received, Order shipped, Order delivered, Product back in stock, Cash-on-delivery confirmation code. Sign-in code stays.
- WhatsApp messages card: the same but the code. The queue and volunteer events stay.
- The events carry `'shop' => true` in `pg_sms_message_events()` / `pg_whatsapp_message_events()`; `pg_sms_message_event_shown()` and `pg_whatsapp_message_event_shown()` read it with `pg_shop_off()`. The last argument is the shop's state for tests: another test file defines `ECOMMERCE` in the same process.
- The "n of m on" line of each card's row counts only the events shown.

## How does a save keep the hidden settings?
- SMS: hidden fields carry the switch and the text (`pg_sms_message_event_hidden_fields()`), as for the accounting and booking events.
- WhatsApp: one hidden mark, `wa_msg_<event>_kept`; the save takes the stored row as it is. The values are not carried, because a switched-on event whose template Meta no longer approves would be refused in a field nobody sees, and the whole category with it.
- The mark comes from the form, not from the switch at save time: a form drawn with the shop off and saved after it is on again still loses nothing.

## Is a hidden message still sent?
- Its switch is not changed, so an order placed before the shop was switched off is still told of its shipping.

## Why?
- #18018: the messages were listed with the shop off. `tests/shop_off_automatic_messages_test.php`.
- #18020, met beside it: in Create Campaign Profile the store credit fields stayed under the next action, as `change_email_campaign_profile_action()` did not close `#credit_fields_row`. A new row of that form is closed there too; `tests/campaign_profile_action_rows_js_test.php` compares the script's rows with `pg_email_campaign_profile_action_rows()`.

Related: docs/memory/platform/sms-order-messages.md, docs/memory/platform/whatsapp-order-messages.md, docs/memory/commerce/shop-off-classic-pages.md, docs/memory/ui/email-campaign-profile-row-rules.md

---
name: bug-hunt-areas-communication-settings-fold
description: Bug hunt of Site Settings › Communication's folded rows (2026-12-09): what was read, the WhatsApp and İYS rows' switched-off and unusable states fixed, what was left and why
module: communication_settings_fold
---

## What was read?
- `includes/fn/communication_settings_fold.php` (every row's line and pill), `includes/settings/contact.php` (the facts each row reads), `includes/settings/fold.php` (which row opens), `tests/settings_communication_fold_test.php`.
- Checked against their readers: `pg_sms_app()`, `pg_sms_settings_provider()`, `pg_sms_ready()`, `pg_whatsapp_app()`, `pg_whatsapp_ready()`, `pg_iys_settings_before()`, `pg_iys_app_complete()`, `pg_chat_site_enabled()` and the first message of `chat.php`, `pg_user_picker_label()`, the message settings' normalizers.

## What was fixed?
- The WhatsApp and İYS rows said "Not set up" for any account that was not switched on and complete. A stored account switched off now reads "Set up, but switched off" with an Off pill; one switched on that cannot be used (a secret the site's key no longer reads, a field left empty: nothing is sent) reads "Switched on, but the account cannot be used" with an amber "Not connected" pill and asks for attention, so the pane opens on it, as the SMS row did already.
- `pg_contact_fold_connection($connected, $on, $stored)`; WhatsApp passes `pg_whatsapp_app()`'s `enabled` and `stored`, İYS its `enabled` and a non-empty `user`.

## What read clean?
- Order, names, icons and tones of the seven rows; every line goes through `lang()` and has its Turkish (`check_lang.php`).
- Chat and Chat on the site: Chat off wins over the bubble; no operator and a deleted operator ask for attention, as `chat.php` refuses a visitor's first message then.
- SMS: the provider shown is the card's own (`pg_sms_settings_provider()`), switched on without a complete account asks for attention.
- SMS messages counts only the events the card offers (ERP, bookings); WhatsApp messages counts a switch only with a template (`pg_whatsapp_message_normalize()`), as the sender does.
- Settings never saved read as off (`prep.php` defaults to 0); the pane has one gate (`pg_settings_may_open('contact')`), so no row is drawn for a manager who may not open a part.

## What was left, and why?
- With two SMS providers, one switched on but incomplete and another stored but off, the row and the card show the stored one; nothing sends either way, and the choice of which provider the card shows is the card's, not the row's.
- Messages switched on while their channel is not set up read "Not set up: no message is sent" with no attention: the channel's own row already asks when it is switched on and broken.

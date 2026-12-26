---
name: sealed-values-places
description: Every file that seals or opens a value with the site's encryption key, by sealed form and the table and column it keeps; checked by a test
---

## What are the forms?
- Ciphers and checks: `sealed-values-census.md`. A caller of `encrypt_string_with_iv()`, `pg_connect_seal()`, `encrypt_credit_card_number()`, `pg_sealed_value_seal()`, `openssl_encrypt()` or one of their openers is named here, or `tests/sealed_values_census_test.php` fails.

## Which files hold the ciphers?
- `includes/authentication.php` (the authenticated pair, the `iv` openers), `includes/fn/auth.php` (`iv` writer), `includes/fn/connect.php` (`connect`; also `connect_apps.secret`, `connect_accounts.secret`), `includes/fn/ecommerce.php` (`card`), `includes/fn/payments.php` (`gateway` in `config`; `connect` for payment drivers), `includes/fn/reseal.php` (every kind, the Reset Encryption Key run).

## Where is the iv form kept?
- `includes/api/outbound/connectors/base.php`: `marketplace_accounts.credentials`.
- `includes/erp/edoc/registry.php`: `erp_edoc_providers.credentials_enc`, `settings.session_enc`.
- `includes/fn/parasut.php`: `config.parasut_credentials_enc`. `includes/fn/backup.php`: `config.backup_remote_settings`.
- `includes/fn/product_feeds.php`: tokens inside `config.product_feeds`. `includes/fn/signin.php`: `config.oauth_google_client_secret`.
- `includes/fn/mfa.php`: `user_mfa.totp_secret`, `user_mfa.pending_secret`. `includes/fn/subscriptions.php`: `subscriptions.card_ref` (tried by `includes/fn/subscription_renewal.php`).
- `includes/translate/store.php`: `config.translation_google_key`. `includes/fn/event_tickets.php`: `config_text` `event_tickets_key`.
- `includes/fn/supplier_feed_screen.php`: `supplier_feeds.secret`. `includes/fn/prototype_links.php`: `prototype_links.token_secret`.
- `includes/workspace/mcp.php`: `ws_mcp_servers.secret`. `includes/workspace/calendar_feed.php`: `ws_calendar_feeds.token_secret`.
- `includes/workspace/flow_web_start.php`: `config_text` `ws_flow_web_*`. `includes/workspace/agents.php`: `ws_agents.key_sealed`, `ws_agents.door_secret_sealed`.
- `includes/workspace/voice.php`: `config_text` `ws_voice_key`, `ws_voice_speech_key`. `includes/workspace/calls_settings.php`: `config_text` `ws_calls_turn_secret`.
- `includes/file_store_serve.php` opens the storage secret of `connect_apps`.
- `includes/fn/site_copy.php` keeps none: it opens a few to see which senders work in a copy.
- `includes/fn/person_marks.php`: `config_text` `person_mark_keys` (`person-marks-outlive-key-reset.md`).

## Where is the connect form kept?
- In `connect_apps.secret`: `includes/fn/whatsapp.php`, `includes/fn/mail_webhook.php`, `includes/fn/carrier_webhook.php`, `includes/fn/carrier_labels.php`; read by `includes/fn/captcha.php`.
- In `connect_accounts.secret` (service rows): `includes/workspace/calendar_sync.php` (`ws_calsync:<user id>`).
- In `config_text.value`: `includes/fn/activitypub.php` (`ap_keys` private), `includes/fn/ad_conversions_meta.php`, `includes/fn/ad_conversions_tiktok.php`, `includes/fn/ad_conversions_ga4.php`, `includes/fn/place_tiles.php` (`place_map_tiles` key).
- `includes/workspace/mail_add.php` and `includes/workspace/mail_settings.php`: `ws_mail_boxes.settings` secret; `includes/fn/mail.php` opens its copy in `mail_outbox.properties`.
- `includes/workspace/github_links.php`: `ws_channel_links.secret`. `includes/fn/cloudflare_connection.php`: the Connections screen's posted `cloudflare_checked`, not stored.

## Where is the card form kept?
- `submit_order.php` writes `orders.card_number`; `liveform.class.php` seals the typed number in the PHP session.
- Opened for the order screens: `view_order.php`, `includes/fn/order_export.php`, `view_order_report.php`, `print_order.php`, `get_order_receipt.php`, `get_order_receipt_in_plain_text.php`, `get_view_order_screen_content.php`.

## Where is the ical form kept?
- `includes/workspace/personal_ical.php`: `ws_holiday_feeds.url`, sealed with the site's key in its own code.

Related: docs/memory/core/sealed-values-census.md

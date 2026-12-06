---
name: encryption-key-reseal-registry
description: Reset Encryption Key re-seals what pg_reseal_registry() lists, last in the same save; the entries, kinds and JSON fields, done/skipped/failed counts, the $key parameters of the sealing helpers
module: reseal
---

## What does a key reset seal again?
- The key-reset block is the last thing `security.save.php` does: `pg_write_config_file()`, then `pg_reseal_run($old, $new)` (`includes/fn/reseal.php`), while `ENCRYPTION_KEY` still holds the old key. No write before it in that save seals a value: Apple's application, the CAPTCHA keys and the Google client secret are typed on their pages of Connections (CX11f, CX10b), and the reseal carries them over with the rest.
- `pg_reseal_registry()` lists: `orders.card_number`, the gateway secrets, `connect_apps` / `connect_accounts.secret`, `marketplace_accounts.credentials`, `erp_edoc_providers.credentials_enc`, config `parasut_credentials_enc`, `backup_remote_settings`, `product_feeds` (token_secret of each format), `oauth_google_client_secret` (+ its IV column), `translation_google_key`, `ws_claude_token`.
- Rows: `user_mfa` totp_secret and pending_secret; `subscriptions.card_ref` (sealed shape only); `ws_mcp_servers.secret`, `ws_calendar_feeds.token_secret`, `ws_mail_boxes.settings` (its `secret`), `ws_channel_links.secret`, `supplier_feeds.secret`, `prototype_links.token_secret` (added in #13322).
- And config_text: `ap_keys` (`private`), `ws_voice_key`, `ws_voice_speech_key`, `event_tickets_key` (`commerce/event-tickets-key.md`), `place_map_tiles` (`key`).
- A new value sealed with the site's key gets an entry and a label; `tests/reseal_test.php` checks tables and columns against the migrations.

## What does an entry hold?
- `area` (counts are grouped by it), `table`, `column`, `key` (primary key, `''` for the one-row `config`), `kind`, `where` (SQL picking the sealed rows; code, never input).
- Optional: `iv_column` for an IV in its own column, `width` for `gateway`, `json` for an `iv` value that is JSON, `fields` (paths such as `formats.*.token_secret`) for sealed values inside a JSON column, `json_flags` for how that column is written.
- Kinds: `card` (`encrypt_credit_card_number()`), `gateway` (`pg_gateway_secret_seal()`), `iv` (`encrypt_string_with_iv()`), `connect` (`pg_connect_seal()`).

## What do the counts mean?
- `pg_reseal_value()` answers `done`, `skipped` (does not open with the old key: unreadable already, left as it is) or `failed` (opened, could not be sealed); a `fields` entry counts each value inside.
- The write is `UPDATE … WHERE column = <value read> [AND key = …]`; a failed write counts as failed. One that changes no row reads the row again and reseals it, three tries at most (`pg_reseal_row()`, #13871).
- The run never stops halfway (the new key is on disk): a card under an old key over 32 characters is skipped (#13322); time limit and user abort are lifted, a failed read is logged (#13871).
- `pg_reseal_run()` returns `areas` => area => done/skipped/failed and `seconds` (the plan's request-budget question). The notice shows the done counts, a warning the failed ones. A missing table or column counts as nothing.

## Is the save request enough for a big site?
- Not measured yet (`seconds` gives it); the time limit is lifted. Moving the re-seal to the general job would be a decision question.

## Why is a JSON value checked after opening?
- `iv` and `connect` values are AES-256-CBC without a MAC: a wrong key passes the padding check about once in 256 tries. `connect` values and `json` entries must decode to an array. A non-JSON value not sealed with the old key can be re-sealed as garbage; it was unreadable already.

## Which helpers take a key?
- `encrypt_string_with_iv()`, `decode_ssl_keys()`, `pg_connect_seal()`, `pg_connect_unseal()`, `pg_connect_can_seal()`: a last `$key = null`, null is `ENCRYPTION_KEY`. `pg_ssl_keys_open()` answers `null` instead of `''` when a value does not open.

Related: docs/memory/commerce/payment-gateway-secrets.md, docs/memory/ui/settings-security-cards.md

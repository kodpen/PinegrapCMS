---
name: unsplash-access-key
description: The Unsplash access key: kept as the client_id of the connect_apps row "unsplash", typed on its page of Connections, read by pg_unsplash_key(); the constant UNSPLASH_ACCESS_KEY is no longer read
module: unsplash
---

## Where is the key kept?
- In the `connect_apps` row of provider `unsplash`, as its `client_id`, readable; `secret` empty, `enabled` 1. No schema step, no encryption key needed (`pg_unsplash_key_save()`).
- Readable on purpose: it is Unsplash's public client id, sent from the browser of people who edit images (`workflow/decisions-made-access.md`). Its page shows it back in a plain text box.
- Since CK1 (plan config-keys-to-settings, owner 2026-12-06, `workflow/decisions-made-product-181.md`): the constant `UNSPLASH_ACCESS_KEY` of `data/config.php` is read nowhere. No site defined it, so nothing was carried over.

## Who reads it?
- `pg_unsplash_key()` (`includes/fn/unsplash.php`, once per request): '' without a row or with the row switched off.
- `pg_editor_bridge_script()` (`includes/fn/editor.php`: the rich text editor's and the picker's Unsplash dialog) and the Artifact Canvas config (`includes/fn/image_editor.php`, Import › From Unsplash, `ui/image-editor-unsplash.md`). Without a key neither offers Unsplash.

## Where is it typed?
- Connections › "Unsplash", group "Other" (registry state kind `app`, key `unsplash`), its own page for role 0 to 2, as Figma's: "Status" ("Not connected" with "No access key is stored.", or "Connected" with the rose "Disconnect", which asks once), "Connection details" (one box "Access key", "Save" alone), "Where it is used" (one row to the Artifact Canvas with an On/Off pill). Drawn as boards A and B of `cloudflare-keys-drawing.md`.
- A typed key passes `pg_unsplash_key_clean()`: trimmed, letters, digits, `-` and `_`, 20 to 128 characters; else the box is marked and nothing is stored. Save and Disconnect write a Site Log line without the key.
- On a demo site (`pg_demo()`) or before the database upgrade the page takes no key and says why (`pg_unsplash_settings_refusal()`).

Tests: `tests/unsplash_test.php`.

Related: docs/memory/platform/cloudflare-keys-drawing.md, docs/memory/ui/image-editor-unsplash.md, docs/memory/api/connections-registry-rows.md

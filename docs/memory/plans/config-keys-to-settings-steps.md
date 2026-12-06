---
name: config-keys-to-settings-steps
description: Plan config-keys-to-settings, the steps: CK1 Unsplash key, CK2 Cloudflare token and zone, CK3 the narrowed Cloudflare Tools page, CK4 Purge cache clears Cloudflare too
---

## CK1: what does it do?
- A row "Unsplash" in the group "Other" of `connections_registry.php`, with its page on `connections.php` (role 0 to 2, as Figma's): one box "Access key", "Save"; "Disconnect" in "Status".
- The key is kept as the row's `client_id`, readable: it is sent to the browser of people who edit images. A reader in a new `includes/fn/unsplash.php`; `includes/fn/editor.php` and `includes/fn/image_editor.php` ask it in place of the constant.
- On a demo site (`pg_demo()`) the page takes no key and says why, as `pg_sms_settings_refusal()` does.
- Sandbox: a key saved, then the image editor's Unsplash tab is there; removed, it is gone.

## CK2: what does it do?
- The row "Cloudflare" is listed for an administrator (role 0) whether connected or not; today it shows only when both constants are set, and reads "Connected" whatever Cloudflare says.
- Its page: a password box "API token" and "Check the token" (`user/tokens/verify`, then the zones the token reads); then a select "Zone", the one matching the site's host chosen; "Save". No Zone ID or Account ID box: both come from the chosen zone.
- The token is sealed in the row's `secret` and never shown back; an empty box keeps it. Zone id, zone name, account id and the saving date go into `options`. A Site Log line on save and on disconnect, without the token.
- One reader for the connection; `cloudflare.php`, the menu entry in `includes/settings/registry.php` and the row's state ask it. The two lines leave `data/config(default).php`.
- On a hosted or demo site (`pg_hosted()`): the row with one muted line and no page; `cloudflare.php` refuses.
- Pure functions with tests: the zone chosen for a host, the row's state.

## CK3: what does it do?
- `cloudflare.php` becomes one column of cards: "Traffic" (period: 24 hours, 7 days, 30 days), "Cache", "Images" (the WebP rule as it is), "Protection" ("Under Attack Mode", "Always Use HTTPS"), "DNS Records". The head names the zone, its plan and state, with a link "Connection".
- "DNS Records" folds; the fold is remembered for the user, and while folded the records are not read. Add, Edit and Delete as today.
- Leave the page with their reads, helpers, tests and texts: Zone Logs, Firewall Events, Audit Logs, the Brotli and Rocket Loader switches, the periods "All Time" and "Custom".
- "Development Mode" is named "Cloudflare development mode", with its line.
- Not verified by the plan: the page against a live Cloudflare account. The PR says what it could try.

## CK4: what does it do?
- The switch "Clear it together with Pinegrap's cache" on the "Cache" card, kept in the row's `options`, on by default.
- `pg_purge_caches()` (`includes/fn/system_status.php`) also asks Cloudflare to purge everything when the site is connected and the switch is on; a short time limit; a failure is named in the purge's result and stops nothing.
- A test of the pure part: when the call is made.

Related: docs/memory/plans/config-keys-to-settings.md, docs/memory/platform/cloudflare-keys-drawing.md, docs/memory/platform/sms-provider-layer.md, docs/memory/api/connections-registry-rows.md

---
name: api-panel-gate
description: How panel code loads a gated includes/api/ file (keys.php, scopes.php) after init.php: pg_api_panel_require(), the empty page it fixed, the test that refuses a bare require
module: api_gate
---

## How does panel code load keys.php or scopes.php?
- Through `pg_api_panel_require('keys')` / `('scopes')` (`includes/fn/api_gate.php`, #13021): it defines `PG_API_PANEL` unless `PG_API_ENTRY` or `PG_API_PANEL` is set, then `require_once`s `includes/api/<name>.php`. A name with a path, a dot or an extension is refused (`false`).
- Users: `ws_github_app_id()` (GitHub links), `ws_ai_key_post()`, `ws_claude_key_post()`, `ws_assistant_key_scopes()`, `ws_settings_claude_setup_drawer()`, and the "Pair a device" row of the account menu (`includes/fn/output.php`, scopes and devices).
- A root entry point (`api_settings.php`, `api_docs.php`, `connected_apps.php`, `agent_guide.php`, `device_pairing.php`) still defines `PG_API_PANEL` at its top and requires the files itself.

## What did a bare require do?
- `keys.php` and `scopes.php` start with `if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) exit;`. Required from a screen that defines neither, the request ended with HTTP 200 and an empty body, nothing in the Site Log or PHP error log.
- Seen on Connections > GitHub (`connections.php`): the first "Link a repository" save made the "GitHub" application and stopped there (#13017). The Claude and Pinegrap AI key buttons were open only because `includes/settings/workspace_assistants*.php` define the constant.

## What keeps a next caller from meeting it?
- `tests/api_panel_gate_test.php`: any file under `pinegrap/` outside `includes/api/` that requires `includes/api/keys.php` or `scopes.php` fails, unless it is a root file defining `PG_API_PANEL`/`PG_API_ENTRY` before the require.

## What may a function of a file loaded alone call?
- A file loaded with `pg_api_panel_require()` comes without `includes/api/auth.php`, `db.php` and the rest of the API entry. A function the panel can reach answers from its own file or loads what it needs; it never calls into one of those.
- `api_current_device()` (`includes/api/devices.php`) answers null when `api_current_app()` is not defined: outside an API call there is no device. Before, the panel home (`welcome.php`) answered HTTP 500 for a person whose "Signals" held a mention in a direct message, because `ws_direct_can_read()` saw `function_exists('api_current_device')` true after the account menu loaded `devices.php` (#15837, issue #15835). Test: `tests/api_device_panel_load_test.php`, in a PHP process of its own.

---
name: assistant-setting-proposed
description: How Pinegrap AI proposes a site setting: the one record without an id to read first, the values and the screen it is told, "it is already so" (#21868)
module: settings_fields
---

## How does an assistant know the record?
- The settings are one row, so there is no id to guess: `propose_change` takes the kind `setting` without the "Do not guess ids" check, and its id is always 1 (`ws_ai_standing_id()`, `ai_standing.php`). Before, Pinegrap AI could propose no setting at all (#21868, PR #21884).
- `setting` and `maintenance_page` are the only such kinds of `ws_change_types()`. A new one is added to `ws_ai_standing_id()`; every other kind keeps the check.

## Who gets a card?
- The right is asked after the check, as before: roles 0 to 2 (`ws_change_allowed()`). Anybody else gets no card and is told neither the values nor the screen.

## What does the tool answer?
- `settings`: for each screen of the fields named, its name, its address with the card's anchor, and the values as they stand. So "it is already so" can be said when nothing differs, and the right screen is linked.
- This stands in the answer, not in the tool's description, which has no room left.

## Why are the screens' names not read from the settings registry?
- The registry is large and ends the request when `PG_SETTINGS_MENU` is not defined. `ws_ai_standing_screens()` has the three labels, and `tests/workspace_ai_standing_test.php` holds them against the registry.

Related: docs/memory/workspace/workspace-setting-change.md, docs/memory/workspace/pinegrap-ai-overview.md

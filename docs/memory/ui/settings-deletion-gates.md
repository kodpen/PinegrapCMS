---
name: settings-deletion-gates
description: Site Settings › Accounts and sign-in › Deleting many at once: its two switches ("Delete everything a filter matches", the assistants' bulk deletes), what each opens, the old place
module: security_settings_fold
---

## Which two switches stand in the row?
- "Delete everything a filter matches": `config.mass_deletion`, read as `MASS_DELETION`.
- "The assistants may propose deleting records in bulk": `config.ws_ai_bulk_delete`, read by `ws_bulk_delete_allowed()`. Drawn only where the Workspace is there and ready (`ws_bulk_ready()`).
- Each keeps its own column, value and line. Architect (2026-12-25): one row, no joined switch, because a site with the two set differently would lose one of its answers. #20954.

## Who changes them?
- An administrator only, as the other rows of `ui/settings-accounts-admin-rows.md`.
- A switch that is off is not posted, so a hidden field beside each (`mass_deletion_card`, `ws_bulk_card`) says it was drawn to be changed; without it nothing is written. `pg_security_deletion_posted($user, $post, $marker, $field)` gives true, false, or null for "leave the stored value alone".
- The assistants' switch is written only when it differs, as each write leaves its Site Log line.

## What does "Delete everything a filter matches" open, and what does it not stop?
- On: Contacts and Submitted Forms delete everything their filters match, and whoever opens the Site Log, the Performance Log, the Firewall Log or the 404 Log can clear it.
- Off: rows ticked in a list are still deleted together, and one by one; administrators still clear the last three logs (`pg_log_clear_allowed()`); nobody clears the Site Log, which reads `MASS_DELETION` itself. (confirmed 2, 2026-12-25)

## What does the row's line say?
- Off: "Only selected items in lists", short because the line has 140 to 194 px at 390 px.
- With both switches one sentence for each and no pill, as one word cannot stand for two answers; with the first alone its own line and pill: `pg_security_fold_deletion($on, $assistants)`.

## What leads here from Assistants and agents?
- One line in its row "Permissions" (`ws_assistants_fold_bulk_line()`), a link for whoever may open the category. Anchors `ws-bulk` and `pgset-ws-bulk` open this row, also when the address names the old category: `open()` of `backend.src.js` follows a card that moved to another one.

Tests: `tests/settings_deletion_gates_test.php`, `tests/settings_assistants_fold_test.php`.

Related: docs/memory/ui/settings-accounts.md, docs/memory/ui/log-screens-one-clear.md, docs/memory/workspace/workspace-assistant-settings.md

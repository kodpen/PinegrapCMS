---
name: settings-deletion-gates
description: Site Settings › Accounts and sign-in › Deleting many at once: its two switches ("Delete everything a filter matches", the assistants' bulk deletes), what each opens, who changes them, the old place
module: security_settings_fold
---

## Which two switches stand in the row?
- "Delete everything a filter matches": `config.mass_deletion`, read as `MASS_DELETION`.
- "The assistants may propose deleting records in bulk": `config.ws_ai_bulk_delete`, read by `ws_bulk_delete_allowed()`. Drawn only where the Workspace is there and ready (`ws_bulk_ready()`).
- Each keeps its own column, value and line. Architect (2026-12-25): one row, no joined switch, because a site with the two set differently would lose one of its answers.

## Who changes them?
- Both gates are changed by an administrator only, judged on the server at the save. A posted value from anybody else is left out and the rest of the pane is saved.
- For anybody else the switch is drawn as it stands, not changeable, with a line saying who changes it.

Related: docs/memory/ui/settings-accounts.md, docs/memory/ui/log-screens-one-clear.md, docs/memory/workspace/workspace-assistant-settings.md

---
name: settings-accounts-admin-rows
description: Site Settings › Accounts and sign-in: the rows only an administrator changes, how the save judges them, how they are drawn for a manager and a designer, the one door that writes them
module: security_settings_fold
---

## What is the rule, and where does it stand?
- The rows of `pg_security_admin_fields()` are changed by an administrator only (role 0), judged on the server at the save. A posted value from anybody else is left out, the stored value stays and the rest of the pane is saved. #20954.
- That function lists each row with the fields it posts. A control added to one of these rows goes into the list; the test reads the drawn names and fails otherwise.

## How does the save judge it?
- `security.save.php` asks `pg_security_admin_may($user)` first and takes the rows' fields out of the post before any check, so a range check refuses nothing for a manager. Every write of a row's column also asks it: a switch that is off is not posted, so a missing field must not be read as off.
- The screen posts none of these fields for a manager or a designer. A post that holds one was made by hand: one Site Log line a save names the rows.

## How are the rows drawn for the others?
- `$security_card()` makes the card body a `<fieldset disabled>`: every control in it stands as it is, none is posted, links stay links. The last line says "Only an administrator can change this."

## Which doors write these values?
- One: the category's save, in the dialog (`settings_pane.php`) and on the page (`includes/settings/screen.php`) alike. The API and the MCP tools have no settings endpoint (`api/api-settings-no-endpoint.md`), and the settings an assistant may propose (`pg_settings_field_catalogue()`) hold none of them. A new door has to ask `pg_security_admin_may()`.

Test: `tests/settings_deletion_gates_test.php` (one table for the save, the drawing and the doors).

Related: docs/memory/ui/settings-accounts.md, docs/memory/ui/settings-deletion-gates.md, docs/memory/workspace/workspace-setting-change.md

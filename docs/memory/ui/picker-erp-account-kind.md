---
name: picker-erp-account-kind
description: The picker's ERP account kind: an active account by id, searched on the server by name, tax number, e-mail and number, open with the ERP right; pgPicker.set() for a record created beside a field
module: picker
---

## What is the ERP account kind?
- Row `erp_account` of `pg_picker_kinds()` (`pg_picker_erp_account_kind()`, `includes/fn/picker.php`): source `erp_accounts`, stores the account id, no tree, no upload. A record kind, drawn as `picker-product-kind.md` says (`'browse' => false`).
- The reason: the screens wrote every account into a select; 12,300 options took 2 seconds in the browser (#17941).

## What does the search match?
- The columns the ERP account list searches: name, tax number, e-mail (`pg_picker_erp_account_search_sql()`), folded as the picker folds ("isik" finds "Işık").
- `erp_accounts` has no code column. "42" or "#42" finds the account of that id, listed first.
- The line under a name is tax number, city and `#id`: two accounts of one name are told apart.

## Who may ask for it?
- The rule of `validate_erp_access()`: the module on, and role 0 to 2 or `manage_erp` (`pg_picker_erp_rights()`). `pg_picker_kind_open()` asks it, so `picker.php` answers 403 without the right; folder rights are neither needed nor enough.
- A new caller of `pg_picker_access_verdict()` must call `pg_picker_kind_open()` too: for an `erp` kind the verdict alone says ok to a User.

## What about a passive account?
- Never offered. A stored or linked id that is passive or gone leaves the field empty and posts nothing, as the select that did not list it.

## How does a script write a pick into a picker field?
- `pgPicker.set(node, {value, text, type, detail})`, for a record just created beside the field; it fires `change` on the hidden input. `pgPicker.clear(node)` empties it.
- A screen script that read the select by its id keeps working when the hidden input takes that id (`value_attributes` with `id`) and the text box another one (`id`).

Tests: `tests/picker_erp_account_test.php`.

Related: docs/memory/ui/picker-registry.md, docs/memory/ui/picker-product-kind.md, docs/memory/ui/picker-field.md

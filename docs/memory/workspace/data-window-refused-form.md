---
name: data-window-refused-form
description: A refused form of the Data screen (New table, a table's name, a new or changed column, the import card) comes back open with what was typed and the field marked
---

## What happens when a form of the Data screen is refused?
- The window, drawer or card it was sent from is open again after the redirect, everything typed is in it, the field at fault has `aria-invalid` and the focus, and the reason stands under it (PR #21281).
- Before, New table with an empty name closed and lost the description (#20919); a table's name, a column's options and the names and types of an import were lost the same way.
- The refusal is the server's alone: no `required` holds the form back, as a starter fills an empty name.

## How does it work?
- `workspace_wtables.php` keeps `ws_wtable_screen_typed($_POST, $result, $told)` in `$_SESSION['software']['ws_wtable_typed']`, reads it once and prints it as JSON in `#ws-wt-typed`; `typedBack()` at the end of the page script fills the form by field name.
- `$told` is true where the screen says the reason beside the form already (the columns' drawer): the field is marked and the reason is not written twice.
- The token and the `wt_*` fields are never kept; a file field cannot be filled again.
- A state of another table than the one shown is dropped.

## How does a new form of the screen get it?
- One line in its refused branch: `$_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result);`, with the hash of its drawer in `$back`. The form needs a `wt_action` of its own.
- Change type of a column has its own state (`ws_wtable_retype`) and does not use this.

## Which test holds it?
- `tests/workspace_wtable_typed_test.php`.

Related: docs/memory/workspace/data-tables-screen.md

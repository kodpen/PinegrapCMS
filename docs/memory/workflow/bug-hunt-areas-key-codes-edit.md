---
name: bug-hunt-areas-key-codes-edit
description: Bug hunt of Create Key Code, Edit Key Code and Delete Key Codes (2026-12-10): the two faults fixed, what was read clean and what was left
---

## Which area was hunted?
- `add_key_code.php`, `edit_key_code.php`, `includes/templates/edit_key_code.php`, `delete_key_codes.php` and the shared `includes/forms/key_code_form.php`. The list and its quick edit were hunted before (`bug-hunt-areas-key-code-list-edit.md`), the import with `key-code-import.md`.

## What did it fix?
- Create Key Code with a Quantity above 1 generates every code and never writes the typed Key Code, yet checked it: a typed code already in use, an offer's own code or one over 50 characters refused the whole batch, on a field the screen folds away. `pg_key_code_form_batch_code()` empties the typed code before the checks when more than one is asked for.
- Delete Key Codes emptied the table and sent the user to an empty All Key Codes list with no message. It now counts first and leaves "{var:1} key code(s) were deleted." on the list, and forwards with `go()`.
- Tests: `tests/key_code_form_test.php`, `tests/delete_key_codes_layout_test.php`.

## What was read clean?
- The token and `pg_request_refuse_lists()` on both forms; the edit screen's not-found guard before load, save and delete; the delete posts to the screen's own `?id=`.
- Edit keeps the typed values after an error (`id` is in the form's session, so the record is not loaded over them); Enabled is written only when changed (`enabled_was`).
- Quantity: whole numbers only, the 1,000 limit and the `limit=false` bypass kept in a hidden field across an error.
- Messages: the create notice escapes the code once (`pg_defuse_page_message()` does not escape again).

## What was left, and why?
- An edited key code whose offer was deleted cannot be saved, as on the list (a behaviour question, see the list hunt).
- Checkout's key code lookup (`get_offer_code_for_special_offer_code()`) is outside this area.

Related: docs/memory/ui/key-code-shared-form.md, docs/memory/workflow/bug-hunt.md

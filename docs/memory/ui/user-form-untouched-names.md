---
name: user-form-untouched-names
description: Edit User keeps a stored username or e-mail address nobody touched, even one that would be refused today (not an address, empty, shared by two accounts); only a changed one is checked
module: user_write
---

## Why did Edit User refuse to save an account nobody had changed?
Its e-mail address was stored before today's rules (`ada at example`, empty, `Ada <ada@example.com>`), the username was empty, or another account held the same name. The browser stopped the form (`type="email"`, `required`) or the save answered "The email address is invalid." / "already in use", so not even the role or a right could be changed (#21229).

## What does the save do now?
- `pg_user_form_posted_names($post, $stored)` (`includes/forms/user_form.php`): an untouched username or address is the stored one byte for byte; only a changed address is read as pasted text (`pg_email_address_pasted()`).
- `pg_user_form_names_to_check($post, $stored)` names what differs, and `pg_user_write_problem()` checks those alone. A changed value is still refused when it is bad, empty or taken.
- The list's quick edit asks about the changed cell alone; the `/users` API does so through `api_user_names_to_check()`.
- A save that does not touch the name or address leaves them and what hangs on them as they are: `pg_user_update()` leaves both columns out of the UPDATE. The API keeps the stored address when it is sent back, though its router turns the domain into its xn-- form first (`api_user_fields_apply()`).

## How is the e-mail box drawn?
`pg_user_form_email_attributes($email)`: a stored value that is not an address gets `type="text"` without the input mask (the mask would rewrite it, the browser would hold every save back); a stored empty one is not `required`, nor is a stored empty username. Every other account keeps the e-mail box and its browser check.

## How many queries does Edit User open with?
156 with 41 contact groups, 656 with 541: one `users_contact_groups_xref` query a group. 2,000 more users or 500 more folders add none (measured 2026-12-26).

Tests: `tests/user_form_left_open_test.php`, `tests/user_write_test.php`. Related: docs/memory/core/user-write.md, docs/memory/ui/user-screens-refused-save.md, docs/memory/core/email-preferences-kept-address.md

---
name: erp-accountant-access-row
description: Accounting › Accountant, Settings, "The accountant" row: who is listed, the invitation (a role 3 user with the ERP read-only right), Send the invitation again, Remove access, the Site Log lines
module: erp_accountant_access
---

## Who is listed in "The accountant"?
- Every user (role 3) with `manage_erp` and `manage_erp_readonly`, by username. A pending set password link the panel issued (`pg_set_password_link_issued_at()` > 0) shows amber "Invited", else teal "Has access"; nobody listed, grey "Not invited".
- The row's own pill: "Has access" when anyone has it, else "Invited", else "Not invited" (`erp_accountant_access_row_state()`).

## What does "Send the invitation" do?
- Creates a user with `pg_user_create()`: role 3, `manage_erp` and `manage_erp_readonly`, no other right (`erp_accountant_access_invite_fields()`); the name is the username, a blank name gives the address.
- Mails the set password link with `pg_user_new_account_mail()`, the path Create User's "Notify User" takes (`core/admin-new-account-email-link.md`). A failed send is a warning naming the address.
- Refused: an invalid address; an address a user already has (as e-mail or username), with a link to that user's Edit User; a name another user holds (`erp_accountant_access_invite_problem()`).

## What do the other two buttons do?
- "Send the invitation again": a new set password link by the same mail; the link before it stops working.
- "Remove access": clears `manage_erp` and `manage_erp_readonly`; the person stays a user. Its confirm says so.
- Both touch only an account `erp_accountant_access_is_accountant()` accepts (role 3 with both rights).

## Who may use them?
- `erp_accountant_access_may_invite()`: role 2 or above (may add users) with the ERP settings right, and only while the `manage_erp_readonly` column exists, or the account would get the whole ERP. Others with the Settings tab see the list without the buttons.

## What goes to the Site Log?
- "Accountant {name} was invited.", "The accountant invitation was sent again to {name}.", "Accountant {name} no longer has access to the accounting."

## Where are the tests?
- `tests/erp_accountant_access_test.php` (the pure checks).

Related: docs/memory/erp/erp-readonly-accountant-right.md, docs/memory/core/admin-new-account-email-link.md, docs/memory/plans/erp-accountant-screen.md

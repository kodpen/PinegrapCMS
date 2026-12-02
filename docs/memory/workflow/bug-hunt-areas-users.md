---
name: bug-hunt-areas-users
description: Bug hunt of the Users list, Create User and Edit User after NU1 and FU3 (2026-12-02): four faults fixed, roles and rights read clean, the screens on a sandbox, two faults left open
module: user_write
---

## Which area was hunted?
- The Users list (search, filters, quick edit, Delete Selected), Create User, Edit User and Import Users after NU1 (set password link in the Create User notice, the rights note's title for Designer and Manager) and FU3 (Delete asked in the panel's dialog).
- Read: `add_user.php`, `edit_user.php`, `view_users.php`, `delete_users.php`, `reset_password.php`, `login_as_user.php`, `import_users.php`, `includes/fn/user_write.php`, `includes/fn/user_list.php`, `includes/fn/user_list_edit.php`, `includes/forms/user_form.php`, `includes/user_permissions.php`, the set password link in `includes/fn/auth.php`, the sessions handler of `view_sessions.php`.
- Sandbox: each screen at 1440 and 390 px, light and dark, as an administrator and as a manager; a user created with Notify User off (the link box, copy button), Delete through the dialog, two-step verification turned off from the drawer, a refused save refilled.

## What did the hunt fix?
- The last administrator's greyed Delete was a submit button with only the `disabled` class: Enter or Space on it posted the form without the delete value and saved it ("The user has been saved."). Now `pg_user_form_delete_button()`: locked, a disabled button that posts nothing.
- Edit User's Delete had no `formnovalidate`: a blank Username or a stored address the e-mail field calls invalid held the delete.
- The Password fact read "Last changed <today>" for an account created or reset from the panel whose owner had set nothing. `pg_user_password_state()` with `pg_set_password_link_issued_at()` (a token the panel's HMAC link matches) now says "Not set yet" with the link's end, or that it ran out.
- Locked role cards (a manager's, the last administrator's) said "Changing the role changes the rights below."; `pg_user_form_role_hint()` says why the role stays.

## What read clean?
- Role hierarchy on every path: a non-administrator reaches only lower roles (edit, delete, bulk delete, reset, login as, sessions, two-step off, quick edit); the cards offer only writable roles; a forged role is refused; the list's filters and rows follow the role.
- The set password link: single use (cleared on set), 24 hours, shown only in the notice and never logged; the rights note's title follows the picked role on Create, Edit and Import.

## What was left open?
- An administrator can delete their own account (Edit User, Delete Selected) while another enabled administrator exists; the API, Account enabled and Reset refuse one's own account. A product decision.
- Reset Password & Send Link on a disabled account mails a link that `set_password.php` refuses until the account is enabled again.

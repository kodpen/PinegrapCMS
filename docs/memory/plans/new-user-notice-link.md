---
name: new-user-notice-link
description: Plan (owner 2026-12-01): the Create User notice shows a single-use set password link with a copy button, never the password, when "Notify User" is off; one step, NU1
priority: 6
---

## What is asked?
- With "Notify User" off, Create User printed the new account's random password in its notice (`pg_new_user_notice()`, `includes/fn/auth.php`). Owner (2026-12-01, agent channel poll 12): "Evet, bağlantı göstersin". Decision: `workflow/decisions-made-product-134.md`.

## Which rule holds after it?
- No screen prints an account's password. The administrator who does not notify the user gets the set password link in the notice and passes it on.

## Which steps?
- NU1 (S) the Create User notice without "Notify User": the set password link and its copy button instead of the password. Opened on a sandbox.

## NU1: what does it do?
- `add_user.php` issues the link for a user who is not notified too (`pg_set_password_link_issue()`, `pg_set_password_link()`, as the notified branch of `includes/fn/user_write.php`).
- `pg_new_user_notice()` loses its `$password` parameter. Not notified, with a link: "The user has been created. The user has not been notified. Pass this link on to set a password; it works once, for 24 hours." with the link in a read-only box and the look's copy button (`pg_copy_button()`). Not notified, no link (no `ENCRYPTION_KEY`): "The user has been created. The user has not been notified and can set a password with \"Forgot password\" on the sign-in page."
- `pg_user_create()` no longer returns the password; nothing else reads it (check `import_users.php`, the API and the tests).
- The link is written nowhere but that notice: not the Site Log, not the activity line, not a redirect's address. The notice's parts are escaped where they are printed (`core/output-escaping.md`).
- Met on the same screen: the rights note says "This role carries every right." for a Designer and a Manager, whose cards say "Design and content" and "Content and commerce"; for those two it says "This role carries every right in the areas below."

## NU1: what stays?
- "Notify User" on: the e-mail and its notices. Reset Password & Send Link. Import Users, which shows no password. Accounts already created.

## NU1: tests and screen check
- Red first in `tests/add_user_set_password_test.php`: the notice by notified, sent and link, never a password in any of them; the function's parameter count; the rights note by role.
- Sandbox: a user created with "Notify User" off; the link copied, opened signed out, a password set, the link opened again (refused); the same without `ENCRYPTION_KEY` if the sandbox allows; "Notify User" on unchanged; 1,440 and 390 px, light and dark.
- Memory: `core/admin-new-account-email-link.md` (its line "without notify the administrator still sees it" becomes the rule above).

## Close-out
- The architect deletes this file once NU1 has landed.

Related: docs/memory/workflow/decisions-made-product-134.md, docs/memory/core/admin-new-account-email-link.md, docs/memory/core/auto-registration-set-password-link.md

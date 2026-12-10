---
name: bug-hunt-areas-password-system-pages
description: Bug hunt of the change password and e-mail preferences system pages and their handlers (2026-12-10): two fixes, one issue, what read clean
module: auth
---

## Which area was it?
- The system templates `includes/templates/change_password_system.php`, `change_random_password_system.php`, `email_preferences_system.php`, their screens `get_change_password.php`, `get_email_preferences.php`, the handlers `change_password.php`, `email_preferences.php` and the two widgets in `includes/fn/widgets_account.php`. Earlier hunts that read them: `bug-hunt-areas-password-pages.md`, `-member-accounts.md`, `-newsletter.md`, `-email-preferences-privacy-centre.md`.

## What was fixed?
- A password changed in a "log in as" session: `pg_session_sign_in()` clears `logged_in_as_different_user`, and `change_password.php` read the mark only after it. The member's token was minted into the operator's own `software[auth]` cookie (30 days when remembered) and the sign-out then revoked it. The mark is now read first and put back; no token is minted in such a session.
- The e-mail preferences save led back to a deleted e-mail preferences page in the Recycle Bin (not found): `email_preferences.php` asks `pg_page_type_live_row()`.
- Test: `tests/password_system_pages_hunt_test.php`.

## What became an issue?
- #14901: `get_email_preferences_screen()` and the other `get_*_screen()` lookups in `includes/fn/forms.php` still find a binned page by type alone (the file was held by another PR).

## What read clean?
- `change_random_password_system.php` is drawn by no page: the page type became set password in the legacy migration.
- The templates escape what they print (`h()`, `lang()`); the form token on both handlers; the one-click unsubscribe's signature without a form token (RFC 8058).
- The Google-only "set a password" mode: a disabled account's session ends in `initialize_user()` before the handler runs.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/session-token-binding.md, docs/memory/core/sign-in-page-recycle-bin.md

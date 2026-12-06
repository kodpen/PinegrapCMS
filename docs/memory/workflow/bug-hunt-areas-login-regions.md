---
name: bug-hunt-areas-login-regions
description: Bug hunt of login regions and Log in as (2026-12-06, #13908): the log-in-as mark after a later sign-in, the account field that refused a username, the delete log; what read clean
---

## Which area did the hunt read?
- `get_login.php`, `add_login_region.php`, `edit_login_region.php`, `includes/forms/login_region_form.php`, `login_as_user.php`, the region's output (`get_login_region_content()` in `includes/fn/forms.php`, the `<login>` tag in `get_page_content.php`), the login region list's quick edit (`includes/fn/region_list.php`), `logout.php` with `pg_logout_login_as_return()`, and the sign-in path a region posts to (`index.php`, `validate_login()`).
- Tests: `login_region_form_test.php`, `logout_login_as_test.php`, `login_send_to_test.php`, the other `login_*` tests; the password pages were left to their own hunt.

## What did the hunt fix?
- A sign-in with another account's password inside a "log in as" session kept the session's `logged_in_as_different_user` mark, so that account's sign-out kept its remember-me token and cookie and the browser stayed signed in. `pg_session_sign_in()` clears the mark (`core/login-as-sign-out.md`).
- The login page on the system layout and the login region's form drew the account field as `type="email"` labelled Email; `index.php` takes a username too. The browser refused a username, and an attempt refused for its password came back with the username in a field it would not submit. Both are text fields labelled Email or username with `autocomplete="username"`, as the default screen and the sign-in question screen (`tests/login_identifier_field_test.php`).
- Delete on Edit Login Region logged the posted name box, so an unsaved edit of the name was logged as the region deleted; the stored name is read before the row goes.

## What read clean?
- Disabled accounts: `validate_login()` skips them, `login_as_user.php` refuses them, and `get_page.php` runs `validate_user()` for a signed-in session, so a region never shows a disabled account as signed in.
- `send_to`: the region posts the current path and `index.php` and `send_user_to_login_home()` pass it through `pg_safe_redirect_path()`; the two-step and device-limit screens end there too.
- Log in as: manager gate, the role check (a non-administrator reaches only lower roles), the token, an unknown or array id, oneself; the return to Edit User after sign-out.
- The region screens: designer gate, token, list refusal, name required, at most 100 characters and unique (also on the list's quick edit), the Show Login Form default, all labels translated.

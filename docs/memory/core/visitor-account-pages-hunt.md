---
name: visitor-account-pages-hunt
description: Bug hunt of a site visitor's account pages (2026-12-21, #17264): sign in, sign out, password pages, E-mail Preferences, address book; four fixes, what read clean, what was left
module: auth
---

## Which area was read?
- The visitor's account pages on the site: `index.php` (the sign-in post), `logout.php` and the logout page type, `signin.php`, `forgot_password.php`, `set_password.php`, `change_password.php`, `my_account.php`, `my_account_profile.php`, `email_preferences.php`, `update_address_book.php`, `remove_recipient.php`, their `get_*` screens, and the login, logout, forgot password and address book widgets. PR #17264.
- Earlier hunts of the same pages: `password-pages-hunt.md`, `account-profile-hunt.md`, `member-registration-hunt.md`, `email-address-proof-hunt.md`.

## What was fixed? (tests/visitor_account_pages_hunt_test.php, tests/login_refusal_test.php)
- A refused password on the standard sign-in form went back to `/pinegrap/` without `send_to` (the form reads it only from the query string), so the next, correct try landed on the start page. `pg_login_refused_url()` (`includes/fn/auth.php`) carries a same-site `send_to` back.
- `remove_recipient.php` printed two untranslated English refusals; both go through `lang()` now ("Record not found.", "That address is not in your address book.").
- E-mail Preferences emptied the address box after "Please enter a valid email address." and "That email address is already in use."; the typed address now stays, so one letter is fixed rather than the whole address typed again.
- Without a Set Password page, the links an administrator or an order sends open `/pinegrap/set_password.php`; a refused password then went to the home page and lost the reason, and the confirmation went there too, unprinted. `pg_set_password_screen_path()` answers the built-in screen; `pg_set_password_link()` uses it as well.

## What read clean?
- Address book: rows and edits scoped to the session's user id, refused saves keep the typed values (legacy and widget), widget `pg_controls`, the remove link's token and `send_to`.
- Sign-out: the token check and the "Do you want to log out?" form, "log in as" return, designed logout page and `pg_lang`, the logout widget's posted form.
- Forgot password keeps `send_to` through a refused post (the screen reads it from the liveform). Change password: throttle, the password fields cleared, the session kept only for its own account.
- Login widget: the typed email back after a refusal, `return_to` keeps the page's `send_to`.

## What was left?
- The legacy logout page type signs a visitor out on any GET: `get_page.php` adds the session token itself when it forwards to `logout.php`, so a link to the logout page planted on another site signs the member out. Asking for confirmation there would add a click to every legacy site's Logout menu link, a behaviour change; not decided.
- `email_preferences.php` and `my_account_profile.php` build their error redirect from `$_SERVER['HTTP_HOST']`, not `HOSTNAME`; harmless (the visitor's own request), not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/password-pages-hunt.md

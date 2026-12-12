---
name: login-regions-hunt
description: Bug hunt of the login regions screens, the login region on a page, signin.php and Login as User: what was looked at and read clean
---

## What did the hunt of 2026-12-11 look at?
- Create Login Region, Edit Login Region and All Login Regions on a sandbox at 1440 and 390 px, light and dark: three regions, one with a 100-character name, a create refused for a name in use. No PHP notice, no script error, no sideways scroll.
- At 390 px the closing `</login>` beside the name box is hidden on purpose (`.pg-tag-close` is `display: none` there); the Summary still shows the whole tag.

## What did it fix?
- A provider sign-in (Google, Apple, Microsoft; `signin.php`) kept the device for 30 days and set the remember-me box cookie even with the site's Remember Me off. It now follows the setting, as the password and the passkey do: off, the token lasts for the browser session (`tests/signin_test.php`).
- A login region name holding a tag (`Üye <giriş>`, `a<b`) was saved, but a page looks the region up by the text between `<login>` tags through `strip_tags()`, so it was never drawn. The create and edit screens and the list's in-place rename refuse it with `pg_login_region_name_drawable()` (`includes/forms/login_region_form.php`, `tests/login_region_form_test.php`); a `<` followed by a space still passes.

## What read clean?
- Login as User from Edit User, then the site's Logout: the operator lands on Edit User of the account left, signed in as themselves, with or without remember me (`core/login-as-sign-out.md`).
- `get_login_region_content()`: a refused sign-in from a region goes back to the page with its error; the question screen keeps `login_region` and `send_to`; a search index run draws the signed-out variant (its session is emptied); the page cache bypasses the form (token) and the signed-in variant.
- The list's quick edit of the name checks required, length and a name in use.

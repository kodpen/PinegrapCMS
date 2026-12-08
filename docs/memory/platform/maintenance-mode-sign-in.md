---
name: maintenance-mode-sign-in
description: While maintenance mode holds, the panel's sign-in, forgot password and set password screens keep everyone on the panel's own forms, never the site's sign-in pages; why, and what stays held
module: forms
---

## Where does a signed-out person sign in while maintenance mode holds?
- On the panel's own forms. `pg_sign_in_kept_to_panel()` (`includes/fn/forms.php`) answers true while `pg_maintenance_holds()` is true for `pg_maintenance_settings()`, as it does for a visitor the country restriction keeps to the panel. Opening `/pinegrap/` prints the panel's login form (it posts to `index.php`); forgot password and set password stay on `forgot_password.php` / `set_password.php`.
- It covers a new site held by "design chosen later" too: that hold is maintenance mode itself (`install-design-later.md`).
- Switched off, or past its end time, the site's own sign-in pages serve again, as before.

## Why?
- The site's sign-in is a page of the site: `get_login_screen()` sends to the page with the login widget (`pg_sw_screen_page_url('login')`), and `get_page.php` runs `pg_maintenance_gate()` before every page, so the person got the 503 "Down for Maintenance" screen and nobody could sign in to switch the mode off (issue #14426, PR #PRNUM). Only the database or a listed address got back in.
- The gate is not opened for any page; keeping sign-in to the panel is how the country restriction already solved the same lock-out.

## What stays held?
- A member (role 3) who signs in this way still gets the maintenance screen on the site's pages. After a sign-in, a user's home page is skipped while the mode holds (the panel's next screen answers), as for the country restriction.
- Tested: `tests/maintenance_mode_test.php` (`test_maintenance_sign_in_kept_to_panel`: on, on with a future end, off, past its end). Sandbox with a designed login-widget page: before, `/pinegrap/` 302 to `/user-login`, 503; after, 200 with the panel's form, a wrong password back to the same form, `admin` signed in and opened Site Settings.

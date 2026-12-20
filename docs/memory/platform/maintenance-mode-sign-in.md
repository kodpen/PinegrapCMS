---
name: maintenance-mode-sign-in
description: While maintenance mode holds, the sign-in screens and every software-directory screen drawing a page of a type keep everyone on built-in forms in the panel frame; why, what stays held
module: forms
---

## Where does a signed-out person sign in while maintenance mode holds?
- On the panel's own forms. `pg_sign_in_kept_to_panel()` (`includes/fn/forms.php`) answers true while `pg_maintenance_holds()` is true for `pg_maintenance_settings()`, as it does for a visitor the country restriction keeps to the panel. Opening `/pinegrap/` prints the panel's login form (it posts to `index.php`); forgot password and set password stay on `forgot_password.php` / `set_password.php`.
- It covers a new site held by "design chosen later" too: that hold is maintenance mode itself (`install-design-later.md`).
- Switched off, or past its end time, the site's own sign-in pages serve again, as before.

## Which other screens are kept to the panel?
- Every software-directory screen that draws the site's page of its type: registration and membership entrance, registration and membership confirmation, logout (and `logout.php`'s redirect to the designed logout page), email preferences, view order, my account profile, update address book, affiliate sign up form and confirmation.
- Each asks `pg_page_type_screen_kept_to_panel()` (`includes/fn/forms.php`) before `pg_page_type_live_row()` and, while it answers true, draws its default form in `output_header_secure()` … `output_footer_secure()` (issue #17083).
- The error screen (`get_error_screen()`) prints its message in the panel frame too, never the site's designed or legacy error page.
- The form handlers `email_preferences.php`, `my_account_profile.php` and `update_address_book.php` send the visitor back to their own screen, not to the site's page of the type (which would answer 503 after the save).
- Before, an anonymous visitor got 200 and the site's full page from `/pinegrap/registration_entrance.php` while `/` answered 503.
- Email preferences keeps working: every mail links to `email_preferences.php`, and unsubscribing is a right.

## Do mail bodies change while the mode holds?
- No. A mail body is no visit: `pg_page_type_screen_kept_to_panel($for_mail = true)` answers false. The staff notices pass a host to the confirmation screens (`$host !== null`), the affiliate confirmation mail calls `get_affiliate_sign_up_confirmation_screen(true)`, and `get_affiliate_welcome_screen()` (mail only) does not ask.

## Why?
- The site's sign-in is a page of the site: `get_login_screen()` sends to the page with the login widget (`pg_sw_screen_page_url('login')`), and `get_page.php` runs `pg_maintenance_gate()` before every page, so the person got the 503 "Down for Maintenance" screen and nobody could sign in to switch the mode off (issue #14426, PR #14460). Only the database or a listed address got back in.
- The gate is not opened for any page; keeping sign-in to the panel is how the country restriction already solved the same lock-out.

## What stays held?
- A member (role 3) who signs in this way still gets the maintenance screen on the site's pages. After a sign-in, a user's home page is skipped while the mode holds (the panel's next screen answers), as for the country restriction.
- Tested: `tests/maintenance_mode_test.php` (`test_maintenance_sign_in_kept_to_panel`: on, on with a future end, off, past its end).
- Tested: `tests/maintenance_entrance_screens_test.php` (the gate, a source check over the `get_*_screen()` functions and the error screen, the mail calls, logout, the form handlers).
- Sandbox: unsubscribing from a signed link while the mode holds saved and came back to `email_preferences.php`. Sandbox with a designed login-widget page: before, `/pinegrap/` 302 to `/user-login`, 503; after, 200 with the panel's form, a wrong password back to the same form, `admin` signed in and opened Site Settings.

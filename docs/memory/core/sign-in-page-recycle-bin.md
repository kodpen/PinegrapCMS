---
name: sign-in-page-recycle-bin
description: A single-page type's page (sign-in, account, order, error) in the Recycle Bin is not the site's page: pg_page_type_live_row(), its screens, social sign-up, the comments' sign-in link
module: content, auth, widgets_comments
---

## Which page draws the sign-in screen at /pinegrap/?
- `get_login_screen()` (`includes/fn/forms.php`) draws the site's page of type `login` if there is one outside the Recycle Bin; else the designed page carrying the login widget (`pg_sw_screen_page_url('login')`); else the built-in form.
- Logout, Forgot password and Registration entrance screens read their type the same way.

## Why did an older site show the old "YOUR LOGO / LOGIN" page?
- The starter site of the earlier installer has a legacy page of type `login`. Deleting a page sends it to the Recycle Bin with its `page_type` kept, and the lookup read the type alone, so the deleted page still drew the sign-in screen (#12591).
- A site from the current installer has no legacy `login` page, so it never showed it.

## How is a page type's single page looked up now?
- `pg_page_type_live_row($type, $columns)` (`includes/fn/content.php`), built by the pure `pg_page_type_live_sql()`, leaves out pages in `pg_recycle_bin_folder_ids()`.
- Its callers: the four sign-in `get_*_screen()` functions, `get_page_type_url()`, `pg_sw_sign_in_url()`, `_pg_acct_page_url()`, the account menu's logout link, `forgot_password.php` and `registration_entrance.php`.
- A restored page counts again.
- Test: `tests/page_type_live_page_test.php`.

## Which other system screens skip a page in the Recycle Bin?
- Since #14923 (issue #14901) every `get_*_screen()` in `includes/fn/forms.php` reads its page with `pg_page_type_live_row()`: membership entrance, registration confirmation, membership confirmation, my account profile, email preferences, view order, update address book, error (after the designed error page), affiliate sign up form, affiliate sign up confirmation and affiliate welcome. A deleted page of these types was still drawn before.
- The screens that look the same page up themselves do too: `my_account_profile.php` and `update_address_book.php` (the path after saving), `membership_entrance.php` (the role-3 edit-access folder), `order_history_view_order.php` (the 404 when there is no page) and `email_preferences.php` (its save).
- `forms.php` holds no `FROM page WHERE page_type = '…'` lookup any more; the test fails if one comes back.

## Does an entrance page in the Recycle Bin still let Google, Microsoft or Apple open an account?
- No. `pg_google_signup_allowed()` (`includes/fn/auth.php`) asks `pg_page_type_live_row()` for the registration and the membership entrance; one of them outside the bin, or a live page carrying the registration or membership widget, opens sign-up for every provider. Otherwise the failure screen says no account uses the address.
- Before (issue #17556) it read both types without leaving out the bin, so a site with both pages deleted still made accounts.
- An existing account signs in either way, by its identity or its proven address.

## Where does the "login or register" link of a comment form lead when the entrance page is in the Recycle Bin?
- One function answers for a page's own form (`get_page_content.php`), the Comments widget and its like control: `pg_comments_widget_login_url()`. The visitor comes back to `#software_add_comment`.
- On a page of a visual design: the designed sign-in page first (`pg_sw_sign_in_url()`), the entrance page only without one (#23060, #23081): a guest was sent to the old `/user-login-register`.
- On a classic page: a registration entrance page outside the bin; with none, the designed sign-in page, else `registration_entrance.php`.
- The form's "Get notified" box asks it too on a designed page, back to `#software_watcher`; on a classic page it keeps `registration_entrance.php`.
- Before (left over from issue #17556) both read the type alone, so the link named the binned page's parked address (`/pgbin_<id>_…`), which answers 410.

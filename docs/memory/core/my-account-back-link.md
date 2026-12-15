---
name: my-account-back-link
description: Every way back to My Account (saves, Cancel and Back links, account actions, the panel's My Account row) goes through pg_my_account_url(): the page, else my_account.php
module: feature_pages
---

## Where does a member go back to after an account form?
- `pg_my_account_url($page_url, $software_path)` (`includes/fn/feature_pages.php`, pure): the site's My Account page (`get_page_type_url('my account')`), else `<software dir>/my_account.php`, which shows the built-in account screen (`designer/new-design-feature-pages.md`).
- Called with `pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)` by:
- Redirects after a save or an action: `update_address_book.php`, `my_account_profile.php`, `remove_recipient.php`, `change_password.php`, `order_history_delete_order.php`, `order_history_reorder.php`, `order_history_retrieve_order.php`, `account_security.php` (its fallback when no `send_to` came), and the fallback of `convert_reward_points.php`, `subscription_action.php` and `volunteer.php` when no `send_to` came.
- Cancel and Back links: `get_update_address_book.php`, `get_my_account_profile.php`, `get_change_password.php` and `get_email_preferences.php` (signed-in members only; their layouts print Cancel only for a non-empty address, so without the page it was missing), `get_view_order_screen_content.php` (its Back button and the custom layout's `my_account_url`).
- `my_account_link.php` (the panel's My Account row) and `send_user_to_login_home()` (`includes/fn/content.php`), a plain member's landing after sign-in with no start page.

## Why?
- Without a My Account page `get_page_type_url()` answers false. `go(false)` sent a saved profile or address to the site root, a 404 on a site without a home page, and a Cancel button set `window.location.href=''`, which reloaded the form it stood on.

## What still uses the bare page type address, and why?
- `reorder.php` (an ended reorder link) shows "Go to my account" only when the page exists: it sends the member to the order history, which the built-in screen does not have.
- The store credit and referral reward mails (`includes/fn/store_credit_mails.php`, `includes/fn/referral.php`) leave their "See your store credit in My Account" link out without the page: the built-in screen shows no store credit.
- The designed account widgets (`includes/fn/widgets_account.php`) drop a My Account link bound to an empty address, and `pg_sw_account_done()` comes back to the widget with its notice when there is no page.
- The built-in screen does not print the 'my_account' liveform notice, so "Your profile has been updated." and the other notices are not shown there.

## What guards it?
- `tests/my_account_hunt_test.php`: the helper's answers, and that each file above calls it for every My Account lookup.

Related: docs/memory/commerce/my-account-hunt.md

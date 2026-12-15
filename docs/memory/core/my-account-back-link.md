---
name: my-account-back-link
description: The account's own forms (profile, address book save and remove, their Cancel buttons) go back to My Account through pg_my_account_url(): the page, else the built-in screen my_account.php
module: feature_pages
---

## Where does a member go back to after an account form?
- `pg_my_account_url($page_url, $software_path)` (`includes/fn/feature_pages.php`, pure): the site's My Account page (`get_page_type_url('my account')`), else `<software dir>/my_account.php`, which shows the built-in account screen (`designer/new-design-feature-pages.md`).
- Called with `pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)` by: the save of `update_address_book.php` and `my_account_profile.php`, `remove_recipient.php`, and the Cancel button and the custom layout's `my_account_url` of `get_update_address_book.php` and `get_my_account_profile.php`.

## Why?
- Without a My Account page `get_page_type_url()` answers false. `go(false)` sent a saved profile or address to the site root, a 404 on a site without a home page, and a Cancel button set `window.location.href=''`, which reloaded the form it stood on.

## What still uses the bare page type address?
- `change_password.php`, `order_history_*.php`, `account_security.php`, E-mail Preferences' Cancel and others outside the profile and address book. The order history actions are reached only from a My Account page, so they have one.
- The built-in screen does not print the 'my_account' liveform notice, so "Your profile has been updated." is not shown there.

## What guards it?
- `tests/my_account_hunt_test.php`: the helper's answers, and that the five files call it.

Related: docs/memory/commerce/my-account-hunt.md

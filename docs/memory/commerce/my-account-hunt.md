---
name: my-account-hunt
description: Bug hunt of My Account and the address book as a member sees them (2026-12-15): the two faults fixed, what read clean, what was left
---

## What was the area?
- `get_my_account.php` (the classic My Account screen, `includes/templates/my_account_system.php`), `get_my_account_profile.php` / `my_account_profile.php`, `get_update_address_book.php` / `update_address_book.php`, `remove_recipient.php`. Earlier hunts: `customer-accounts-addresses-hunt.md`, `core/account-profile-hunt.md`.

## What did it fix? (tests/my_account_hunt_test.php)
- Without a My Account page, a saved profile or address went to the site root and the Cancel buttons reloaded the form: `core/my-account-back-link.md`.
- The classic My Account screen named the address book's and the profile's country by the stored English name: `country-names-in-addresses.md`.

## What read clean?
- Order lists (complete, cancelled, incomplete) read by `USER_ID`; the action links carry the session token; the active order gets its cart link.
- The address book save: required fields by the controls a widget drew, the ship to name kept unique per account, an update limited to the account's own row, input kept on an error (the liveform field is an array, so a blanked ship to name still counts as in session).
- Edit form prefill only from the account's own row; a list `id` ignored.

## What was left?
- The classic screen shows Add Recipient and Update only when an Update Address Book page exists, and the profile's Update only with a profile page, though the default screens work; showing them is a product question.
- The recipient's address line prints "City, State Zip" with the comma also when the state is empty.

---
name: account-profile-hunt
description: Bug hunt of the My Account profile screen (2026-12-06, #13982): the three faults fixed, what read clean, what was left
module: widgets_account
---

## What was the area?
- `my_account_profile.php` (the post), `get_my_account_profile.php` (default and custom-layout screen), and in `includes/fn/widgets_account.php` the profile helpers and the account_profile widget. The screen has no e-mail, password or consent field: those live on E-mail Preferences and Change Password.

## What did it fix? (#13982, tests/my_account_profile_hunt_test.php)
- Both files found the account by `$_SESSION['sessionusername']`, the username of the sign-in. After the address (and username) changed on another device, a save wrote an orphan contact and said "Your profile has been updated", or wrote to the account that took the old username. They now read `user_id = (int) $_SESSION['sessionuserid']`, which `pg_session_signed_in()` checks.
- A member without a contact got one with no e-mail address and the column's default `opt_in` 1, not announced. The INSERT now writes `user_email`, the opt-in other contacts of that address have (`pg_my_account_profile_new_contact_opt_in()`: a refusal wins, none means 0 with the mark `opt_in_unasked`), and calls `pg_announce_contact_created()`.
- A post without `pg_controls` (default screen, custom layout) wrote every column, so a layout leaving out a field (fax, time zone) emptied it on each save. `pg_my_account_profile_columns()` lists what was sent; a widget post still writes the controls it drew.

## What read clean?
- Token check, sign-in redirect, `return_to` / `send_to` through `pg_safe_redirect_path()`, single values and salutation list, time zone check, values printed through the liveform, the widget's viewer (`USER_ID`), the tax columns.

## What was left?
- E-mail Preferences and the address book read the session username the same way: issue #13983.
- `business_zip_code` is varchar(10) while every profile form allows 50; the non-strict session cuts a longer code silently.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/account-profile-default-screen.md

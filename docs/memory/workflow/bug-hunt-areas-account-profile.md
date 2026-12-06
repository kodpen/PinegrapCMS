---
name: bug-hunt-areas-account-profile
description: Bug hunt of the My Account profile screen (2026-12-06): my_account_profile.php, get_my_account_profile.php and the account_profile widget's post; what was fixed, what read clean
---

## What was the area?
- `my_account_profile.php` (the post), `get_my_account_profile.php` (the default and custom-layout screen), and the helpers only this screen calls in `includes/fn/widgets_account.php` (`pg_my_account_profile_tax_columns()`, the account_profile widget).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/account-profile-default-screen.md

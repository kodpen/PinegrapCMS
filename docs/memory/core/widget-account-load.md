---
name: widget-account-load
description: How the account, affiliate sign-up and booking widgets' files are loaded since functions.php no longer names them: who calls pg_widget_load(), where the functions others ask went, what it saved
module: widgets_account, widgets_affiliate_sign_up, widgets_booking
---

## Who loads the account widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), a family a file: `account`, `affiliate_sign_up`, `booking`. The caller names the family before the first line that names one of its functions, inside the function that needs it.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md

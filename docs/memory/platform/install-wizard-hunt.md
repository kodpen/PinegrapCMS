---
name: install-wizard-hunt
description: Bug hunt of the installer's steps (2026-12-15): administrator field limits, a server refusal shown in the run area, the replaced site's status caches
module: install_first_day
---

## What was fixed?
- The Administrator step's username had no length limit and the server checked neither field's length nor the address's form. The installer's connection runs without strict mode, so a username over 100 characters was cut silently and could not sign in. Now `pg_install_admin_problems()` refuses both over `pg_install_admin_max_length()` (100, `user_username`/`user_email` varchar(100)) and an address `validate_email_address()` refuses; the inputs carry that maxlength.
- A refusal the server finds after Install (config.php or the files folder not writable, a value the screen let through) redirected the hidden frame to the installation screen; the screen read it as a cut request and said "Please check the server error log". `return_to_form()` now streams the answer when the post came from the screen (`pg_install_posted_from_screen()`: a valid `progress_id`): "The installation was stopped." with the form's errors, Try again and Installation.
- `system_status_cache.json` and `db_health_cache.json` (ten minutes, in the writer's language) survived a new installation over a site: the first dashboard and its brief showed the old site's checks. The installer calls `pg_db_forget_health_caches()` right after the loaded tables replace the old ones.
- Tests: `test_install_admin_problems*`, `test_install_posted_from_screen`, `test_install_forgets_replaced_site_health_caches` in `tests/install_first_day_test.php`.

## What read clean?
- Sandbox, 1,440 and 390 px: Turkish and English, "later" and the classic sample site, through "Set up your site" to the dashboard. Every step's empty Continue, a wrong database password and database name, "Restore a backup instead" with no backup, the Summary rows, the result screen and its lines.
- `assets/js/pg_install.js` (field faults, language tiles and menu, restore toggle, purpose chips and search), `includes/install/language.php`, `administrator.php`, `summary.php`, `includes/install_first_sign_in.php`.

## What was left?
- The classic sample site stamps its 23 sample form records with the installation time. A new installation's first brief does not count them as forms that came in: they belong to the administrator ([[install-starter-samples-owner]]). A site installed before that still counts them.
- The added "Order Shipped" profile is written in English for a German site (`pg_install_order_shipped_profile()` takes en or tr); German has keys for only two of its lines.

Related: docs/memory/platform/install-overview.md, docs/memory/platform/install-new-path-hunt.md, docs/memory/platform/install-site-name.md

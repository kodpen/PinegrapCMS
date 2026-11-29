---
name: dashboard-v2-new-site-default
description: On a new installation everyone starts on the new dashboard: the config_text marker new_installation, the default it gives a person without a row, the first row written, what an upgraded site keeps
module: install_first_day
---

## Who starts on the new dashboard?
- On a new installation, everyone; on an upgraded site or a restored backup, nobody's dashboard changes (`workflow/decisions-made-product-123.md`). The switch on the dashboard stays each person's own.

## How does the site know it is a new installation?
- The installer writes the `config_text` row `new_installation` (value: the install time) with `pg_install_mark_new_site()` (`includes/fn/install_first_day.php`, through `pg_config_text_claim()`), only for a starter site, after the upgrades made the table. Install step line: "Everyone starts on the new dashboard".
- `pg_session_new_installation()` (`includes/authentication.php`) reads it once a request through plain mysqli (`get_file.php` signs in without `functions.php`); no table or no row answers false. The name comes from `pg_session_new_installation_name()`.

## What does the marker change?
- `pg_dashboard_v2_enabled()`: a person with no `dashboard_layout` row reads the marker; a row reads its own `enabled`; user id 0 is off.
- The row first written for a person carries it in `enabled`: the sign-in stamp (`pg_session_sign_in_stamp()`) and `pg_dashboard_v2_layout_write()`. Their `ON DUPLICATE KEY UPDATE` never writes `enabled`, so a row that exists keeps the person's switch; only `pg_dashboard_v2_set_enabled()` (the switch) changes it.
- The installing administrator still gets `pg_dashboard_v2_set_enabled($user_id, true)` (`first-day-sign-in.md`).

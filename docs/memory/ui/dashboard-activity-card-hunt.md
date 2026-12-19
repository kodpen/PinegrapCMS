---
name: dashboard-activity-card-hunt
description: Bug hunt of the dashboard Activity card (widget_7.php, v2 cards/activity.php): comment replies and campaign dates counted unlike the list, binned content under its pgbin_ name; what read clean
---

## What was fixed?
- Comments tile: `pg_activity_daily()` counted replies to form submissions that the list leaves out (`pg_form_reply_out_sql()`), so "N today" could be above the rows. `pg_dashboard_activity_kinds()` now puts the reply condition into `$comment_where`, used by the count and the list.
- Campaigns tile: the count read `email_campaigns.created_timestamp`, the list is ordered and dated by `last_modified_timestamp`; a campaign made yesterday and sent today was listed under today but not counted. Both read the last change now.
- Content kind: a page, folder or file sent to the Recycle Bin is renamed `pgbin_<id>_<name>` and its timestamp moves, so it topped the list as "pgbin_12_about-us". `pg_dashboard_activity_update_row()` names it with `pg_comment_page_label()` and adds "Recycle Bin" to its meta line.
- Tests: `tests/dashboard_activity_counts_test.php`.

## What read clean?
- Gates of every kind against the target screen's own gate: Forms (`FORMS`, role < 3 or `manage_forms`), Orders (`ECOMMERCE`, `validate_ecommerce_access`), Contacts (`validate_contacts_access`, groups subquery), Comments, Users, Campaigns and Site Logs (role < 3; `view_log.php`, `view_users.php` are manager areas). Users: a Manager or Designer sees only roles below their own.
- Content kind: short links role < 3, products/offers under `ECOMMERCE`, calendars `CALENDARS` + per-calendar access, ads and menus per region/menu for role 3, the design layer role < 2 (Designer 1), dynamic regions role 0. Every link target exists and its gate admits the row's reader.
- Escaping: every user field goes through `h()`; log URLs are stripped of anchors; the v2 card turns rows into plain text drawn with `textContent`. Anonymous comment names go through `pg_comment_display_name()`.
- Labels through `lang()`; numbers through `pg_format_number()`; dates through `get_relative_time()`.
- Merge order: newest first, ties broken by `kind:id`, in the old card and the v2 card alike.

## What was left?
- Orders have no chip in the v2 card (only "All" shows them), by `pg_dashboard_v2_activity_chip()`'s design.
- The Content kind's "today" is counted from its 12 rows, a floor when more changed (documented in `pg_dashboard_widget_7()`).

---
name: dashboard-list-links
description: Dashboard greeting and card links open their list on the period and filters they counted; dashboard day windows step calendar days
---

## How does a greeting or card link open the rows it counted?
- Through `pg_dashboard_list_url($screen, $query, $start, $stop)` (`includes/dashboard/widgets.php`, required by `brief.php` too): the list's filters plus the counted period as `start_`/`stop_` month, day and year, which `view_orders.php`, `view_contacts.php` and `view_submitted_forms.php` copy into their session like `pg_sales_map_orders_url()`. A bare link kept whatever range, group or form an earlier visit left in the session and could hide counted rows.
- New contacts this week: the week, `advanced_filters=false`, `contact_group=[All]` (translated, as the list compares it).
- Forms this week, the "N new forms" chip, the Pending forms tile, the "Forms · N" shortcut and the pipeline card's Forms box: `pg_form_visitor_list_url()`, what visitors sent, dates by submission, every other filter reset (`greeting-forms-from-visitors.md`).
- Refunds (greeting and Operations Desk "N more waiting"): `reset=true&status=refund_pending&type=any` from the oldest waiting order's `order_date`; the count is all time and all types, the list's own default is a month of every type (orders-list-hidden-by-filters.md).
- Pending shipments: `reset=true&type=any&quick=to_ship` over the same 30 days the greeting counted (`pg_order_to_ship_list_url()`), the quick filter it counts with.
- New dashboard: the Orders today tile, the "Orders · N" shortcut and the "N new orders" chip through `pg_dashboard_v2_counted_list_url()` (`includes/dashboard/v2/figures.php`): orders `reset=true&status=placed&type=any`; "N tasks done" opens My Tasks with `status=closed` (`dashboard-v2-walk-head.md`).
- Baskets: the greeting's "N baskets" (the week) and the new dashboard's Carts box (its period, `pg_dashboard_v2_pipeline_carts_url()`) open `reset=true&status=incomplete&type=any` over what they counted (#12950). Before, the list's default month: "Today: 2 left" listed a month of carts beside an Orders box that opened its period.
- `status=placed` ("All but incomplete" in the Orders list's Status filter) is what the order figures count: every order but the carts, cancelled ones too. The Orders card's See all and the Activity card's All Orders send it as well. Before, the links sent no status, the list opened on complete or exported, and a cancelled order was counted but not listed.
- Left as it is: the welcome card.

## Which screen does a named shortcut open?
- The screen it names: Page Design Studio (`visual_editor` in `pg_dashboard_v2_shortcuts()`, `figures.php`) opens `view_system_styles.php`, the designs home; it opened `view_styles.php`, the old All Page Styles list (#12590).

## How are dashboard day windows stepped?
- `pg_dashboard_days_back($midnight, $days)` = `strtotime('-N days', $midnight)`, never `$midnight - N * 86400`: across a clock change a day is 23 or 25 hours, so the window started at 23:00 the day before or 01:00. Visitor Summaries (`widget_5.php`) steps "yesterday" and its seven chart dates with `strtotime()` too; the day after the spring change its "Yesterday" chart plotted Saturday.
- `brief.php`'s `$greeting_week_start` and `widget_3.php`'s `$from_week` stay the same expression (`dashboard-card-figures.md`).

Test: `tests/dashboard_test.php`.

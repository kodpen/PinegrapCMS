---
name: report-settings-drawer
description: The order and visitor reports' Report settings drawer (#8709, #8764, #19717): the form inside it, when it opens by itself (arriving, an error; not a change of period), Close
---

## How does the settings drawer behave?
- `<dialog class="drawer drawer-end" id="report_settings">` sits inside the `<form>` (its fields submit, `panel-layout-pitfalls.md`); the toolbar's "Report settings" button opens it (`data-bs-toggle="drawer"`). Field names, the filter builder (`create_filter()`) and Save & Run are as before; Close keeps what was typed; Delete stays for a saved report.
- When it opens by itself is one rule for the order and visitor reports, `pg_list_period_settings_open()` (`includes/fn/list_period.php`), printed as `data-pg-open-at-load` and opened by `pg_report_view.js` through `pgUI.drawer.show()`:
  - `error`: a save came back with an error; always opens, on a saved report too.
  - `new`: arriving at a plain new report (no `id`, no `ready`). The script leaves it shut on Back, Forward and a reload (the page's navigation type).
  - not printed: a saved or ready report, and an address that carries a period (`start_month`, `p`) or a page of the visitor list (`detail_page`).
- The Edit / Cancel Edit pair that showed and hid the form is gone from both reports.
- Its look (sections, 430 px, the foot's buttons, the cross in its head that closes like Close): `look-report-screens.md` (#8981).
- The visitor report's ready reports: `visitors/visitor-report-ready-reports.md`.

## Why does a change of the period leave it shut?
- The period links of a plain new report carry neither `id` nor `ready`, so the drawer came back over the figures at every "Week", "Month" or "Last 7 days", with the cursor in the report's name; on a phone the keyboard rose each time (#19717).
- A new link that keeps the person on an unsaved report needs a part of the address the rule knows.

Tests: `tests/report_settings_drawer_open_test.php`, `tests/order_report_screen_layout_test.php`, `tests/visitor_report_screen_layout_test.php`.

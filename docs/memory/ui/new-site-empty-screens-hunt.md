---
name: new-site-empty-screens-hunt
description: Bug hunt of a new site with no records of its own (2026-12-22, #18227): the panel's lists, reports, dashboard, ERP and Workspace screens empty, then the first record of each kind
---

## How is a site with no records opened?
- `tools/setup_sandbox.sh` with `-d "design_template=later"` added to the installer's post: the baseline is loaded, so no page, product, order, contact, form or booking exists. ERP and Workspace: `config.erp_enabled` and `workspace_enabled` set to 1.

## What does a screen say when its record needs another one first?
- New booking (`edit_booking.php`) with no enabled service or staff: an empty state with "Open booking settings" for a reader who may open them (`pg_settings_may_open('bookings', …)`), else "Ask an administrator…". Before, one grey line and no way on.
- The calendar view (`calendars.php`) with no calendar: "No calendar yet" and Create Calendar in place of Create Calendar Event, whose required calendar list was empty. A role 3 user gets no button.

## Where does Create Product land?
- On `view_products.php?mode=products`. The list keeps its Variant Sets view for the session: the first product made from there came back to "No variant sets yet" under "product was created".

## What else was fixed?
- API Docs' OpenAPI download was an empty file on every site: the gate of `includes/api/resources/batch.php` refused the panel (`api/api-openapi-declarations.md`). `tests/api_openapi_panel_load_test.php` reads every resource file's gate.
- `edit_volunteer_programme.php` without an id ended in a TypeError (500); it opens the list's Add programme, as `edit_queue_place.php` does.
- Work Calendar named somebody under "Most work" with 0 tasks: `most` and `least` are null in a month nobody has work in.
- Dashboard SEO health said "Nothing is missing on the pages." with no page: `pg_dashboard_v2_seo_none()`.
- Database Engine said "4 months: 2026-12 to 2027-02": the table is made in the server's zone, and the job then adds the last month's end at the site's midnight, a second partition of the same month. `pg_visitor_partition_months_count()` counts months.
- Tests: `tests/new_site_first_records_test.php`, `workspace_work_calendar_month_test.php`, `visitor_partitions_test.php`.

## What read clean?
- 304 panel screens with no record, every link with a query two levels deep (1,145 addresses) and the CSV, Excel and PDF downloads among them: no PHP warning, no division by zero. `job.php` on zero rows too.
- All dashboard cards, empty and with one record of each kind.
- First calendar, contact, till, account, product, till sale with invoice and receipt, service, staff member, booking, task, form and submission: each shows in its list and is counted once in the reports looked at.
- "Actions After an Order" counting every product is meant (`view_products.php`). A walk-in sale makes no customer in the Customers Report. A booking staff opened makes no lead (`visitors/lead-earlier-act-own.md`).

## What was left?
- #18286: the first form's page says "Ready to publish" and is refused for its missing name. #18287: the event form's empty calendar list. Both in files held by open pull requests.

Related: docs/memory/ui/dashboard-v2-seo-card.md, docs/memory/ui/calendars-and-events-hunt.md, docs/memory/ui/booking-agenda.md, docs/memory/visitors/visitor-monthly-partitions.md

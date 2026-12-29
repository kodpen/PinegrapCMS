---
name: reports-against-records-hunt
description: Bug hunt (2026-12-29, #23521) of the report screens outside the dashboard, held against the records they count - what was fixed, what read clean, what was left and what was not read
---

## What was fixed (PR #23521)?
- Expenses by category printed one "Uncategorised" line for each kind of missing category, and none opened its own expenses. They are one line, and its link filters the list with `ERP_EXPENSE_NO_CATEGORY` (`includes/erp/expenses.php`).
- The dashboard's Average SEO score tile counted the critical pages and opened the whole Pages list: docs/memory/ui/dashboard-v2-seo-tile.md.
- The problem report's "Last sent" line read a day of 1970 for a stored time near zero; it reads "Never".
- The volunteer report rounded each person's hours to one place, so the lines missed the total; 1 filled of 201 read 0 %, dates were ISO and a volunteer without a name was a blank line: docs/memory/core/volunteer-report.md.
- The queue report's Desk and Staff tables left out the numbers nobody called, so they fell short of the totals: docs/memory/commerce/walk-in-queue-report.md.
- English marks in every language: the surcharge and changed EU VAT rates, a Google rating, the seconds of an assistant's answer, the bounce and complaint rates of the mail health card, and the counts beside the import forms and a new referral source.
- Tests: `erp_expense_no_category`, `dashboard_v2_figures`, `problem_report_send`, `volunteer_report`, `walk_in_queue_report`, `percent_reader_separator`.

## What read clean?
- On a sandbox with visits at the first and last second of a day and on the day summer time ends: the Visitors overview's visits, page views, orders, revenue, conversion rate, landing pages and countries. A visit that saw no page and a visit without a country are left out of their lists, and the screen says how many.
- Read in code only: form summary, site search, first and last touch, experiments, customer rhythm, survey results, feedback, referrals, team and agent reports, polls, event visitors, bookings list, lead sources, the visitor report's table, SMS campaign counts, product insights, Workspace time by person, assistant use by person, best sellers of `report_ai_products.php`.

## What was left, and why?
- `translations.php` writes thousands with a comma in every language: `bump()` in `assets/js/translations.js` writes the same comma back when a row changes state, so both have to change together.
- The application report leaves a removed reviewer's sent scores out of "Reviewer progress" and "Scores by criterion" while the ranking counts them: docs/memory/core/application-review-report.md.
- Megabytes with a point: `includes/settings/features.php`, `includes/workspace/note_media.php`.

## What was not read?
- Memberships, the e-mail campaign screens (docs/memory/platform/email-campaign-report-hunt.md has them), the visits chart by day (it reads `visitor_stats_hourly`, which the hand-made visits did not fill), `seo_links.php`.

Related: docs/memory/ui/report-view.md, docs/memory/visitors/visitor-report-hunt.md

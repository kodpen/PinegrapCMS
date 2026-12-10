---
name: bug-hunt-areas-visitor-reports-list
description: Saved visitor reports list hunt: what was read, the Website Analytics button fixed (no http(s) check, old look, no noopener), the dashboard links left as an issue
module: visitor_reports_list
---

## What was read?
- `view_visitor_reports.php` whole: the access gate, the sort codes and `pg_list_state()`, the list query, the printed rows and their when cells, the toolbar (Create, Overview, Website Analytics, search, sort menu), the delete notice the report screen leaves for it.
- What leads to it: the Visitors menu, `visitors.php`, `view_visitor.php`, the help address, the panel screen search, the dashboard v2 figures and pipeline boxes.
- On a sandbox at 1440 and 390 px: no report, three reports with a long name and an unknown user, the setting empty, `javascript:` and an https address.

## What was fixed?
- The Website Analytics button took the Website Analytics URL setting as it was: a value kept from before the setting was checked (`analytics.example.com`, `javascript:…`) gave a broken relative link or a script link; the Visitors menu already leaves such a value out. It also wore the old `btn btn-sm btn-text` look in a toolbar of `pg-button`s and opened a new tab without `rel="noopener"`.
- Now `pg_visitor_reports_stats_link()` (`includes/fn/visitor_reports_list.php`, loaded by the screen only) gives the button only for an http(s) address, as `pg-button pg-button-ghost` with `rel="noopener noreferrer"`. Tests: `tests/visitor_reports_list_test.php`.

## What was read clean?
- Access is the report screen's own gate (`validate_visitors_access()`), so Create never leads to Access denied. Names are trimmed and required on save, so no row has an empty link. Sort codes and columns agree; the empty list says "No records found.".

## What was left, and why?
- The dashboard v2 figures Visits today and Online now, the Visits chip and the Visits and Page views pipeline boxes lead to this list, which shows none of those figures; the visitor cards already lead to ready reports (`visitors/visitor-report-ready-reports.md`). Outside the area: issue #14886.
- "Select all" stands over a list with no bulk action, as on the order reports list: the list table's shared bar, not this screen's.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-visitor-report.md, docs/memory/visitors/visitor-report-ready-reports.md

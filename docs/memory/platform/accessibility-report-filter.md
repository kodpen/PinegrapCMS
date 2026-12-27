---
name: accessibility-report-filter
description: Accessibility report's Findings table narrowed to one check or one WCAG criterion (view_accessibility.php?code=), the checklist's criterion links, the line naming the filter, counts that agree
module: a11y
---

## How is the Findings table narrowed?
- By one address value, `view_accessibility.php?code=`: a check's code (`a11y_contrast`) or a criterion's number (`1.4.3`), which stands for every check of that criterion. `pg_a11y_filter_codes()` turns it into check codes; an unknown value gives none, and the table shows all findings.
- The rows, the count under a cut list and the totals (`pg_a11y_report_rows()`, `pg_a11y_report_count()`, `pg_a11y_report_totals()`) read the same condition, `pg_a11y_filter_sql()`.

## Where does the filter come from?
- The checklist: the criterion's number links to the criterion, the Result cell to the one check. A criterion none of whose checks found anything is plain text; one is a link on each of its rows, also on a row whose own check found nothing.
- The Automatic check picklist: the checks, and before them "<number> <name> (all checks)" for a criterion with several checks. A criterion with one check selects that check.

## What does the reader see after a click?
- The links end in `#a11y-findings`: the card's heading has that id and `tabindex="-1"`, so the browser scrolls to it and focuses it without a script.
- A line under the heading names the criterion or check with its pages and times, and "Show all findings" leads back. For a criterion with one check the figures are the Result cell's; for several the times are their sum, and a page found by two checks counts once.
- Download PDF is the whole report and does not follow the filter.

Test: `tests/a11y_filter_test.php`.

---
name: form-summary-hunt
description: Bug hunt of Submitted Forms' Summary tab (2026-12-18): the Incomplete status message fixed; counts, filters, folder rule, escaping, language, phone and dark read clean
module: form_summary
---

## What was fixed?
- With the advanced filters on and Status "Incomplete", the Summary said "No submissions in this period." while the Submissions tab listed rows: the summary counts sent submissions only (`forms.complete = '1'`).
- Now (#16325) the empty state reads "The summary counts sent submissions only, and the Status filter shows incomplete ones." (`pg_form_summary_incomplete_only()`, the fourth argument of `pg_form_summary_cards_html()`). Test: `tests/form_summary_test.php`.

## What read clean?
- Counts and shares on a sandbox form with every kind (star rating, 0–10 scale, radio with "Other", check boxes, a two-row table, a ranking, a text area, a date): each bar, average, "N answers" and the "Other" texts matched the stored rows.
- Filters: period, Page pick, Unread, Not answered, Last 24 hours, Unpaid and a field box of the advanced filters (its `EXISTS` subquery over `form_data` runs beside the summary's own join).
- The live search box is not kept in the session (the list driver sends it per request), so the hidden box on the Summary tab narrows nothing; only a `?query=` address does.
- Folder rule: a role-3 user with Manage forms gets 404 for a form outside their folders, by the advanced filters too (the tab's pages come from the forms they can edit).
- Answer texts, option labels and "Other" texts are escaped; every text has its Turkish; 1440 and 390 px, light and dark: nothing scrolls sideways.

## What was left?
- A phone hides the period arrows and the form chooser on both tabs: the shared toolbar's rule, not the summary's.
- A table title or option label is shown as stored; a label kept as HTML text (`&amp;`) was not seen in the designer, whose legend keeps plain text.

Related: docs/memory/ui/form-summary-tab.md, docs/memory/designer/custom-form-summary-read.md

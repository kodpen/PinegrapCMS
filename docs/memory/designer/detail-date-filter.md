---
name: detail-date-filter
description: A detail widget keeps back what its list keeps back: the Site health hint "Detail Date Filters" and the upgrade step that adds the date filter of the list; what counts, what it costs
module: detail_date_filter
---

## What does the Site health hint "Detail Date Filters" say?
- A public detail widget (`form_item_view`) has no date filter while a public list of the same form has one. It names up to 20 widgets with their page, links to the page in the editor and changes nothing. Grey, not scored; no tile while there is none.
- One widget and several have a text of their own (`system_status.php`, `includes/fn/detail_date_filter.php`).

## Which filters and widgets count?
- A date filter: a field "is less than" or "is less than or equal to" the current date, or the current date and time. A fixed day is none. The detail widget needs one on the same field; the operator and the clock may differ.
- A field another public list asks dates still to come of ("is greater than") is left out: those records are listed on purpose (a calendar of what is coming beside what has been).
- Not looked at: a widget for the submitter or for signed-in people, a list with a viewer filter, a detail widget on a page in the Recycle Bin, the drafts or a private folder, one placed only inside another component, the classic page types.

## What does it cost?
- One query over the widgets' settings, never their layouts. The pages' layouts are read (`pg_sw_widget_page_index()`) only when a widget lacks the filter. On 2,744 widgets and 2,412 pages: 13 ms with none, 176 ms with one; System Status keeps its answer for ten minutes and a saved widget drops it.

## What does the upgrade step do?
- `upgrade_2026_11_0_detail_date_filter()` adds the filter only where the stored widget is still exactly the template's: `upgrade_2026_11_0_widget_fingerprint()` compares settings and layout without node ids, page ids, the number behind a linked page's name, the sample date and the order of the keys, against one fingerprint a wording and language.
- It also asks that every public list of the form has the filter and that the form has the date field, or the page would answer "not found" for records a list links to.
- A widget that was changed is named in the notes and left alone. Neither the layout nor `updated_at` is written; the kept pages are drawn again.
- A later step of this kind takes its fingerprints from a run of the template's installation in every language, not from its source.

Tests: `tests/detail_date_filter_test.php`. Related: docs/memory/designer/design-template-going-out-date.md, docs/memory/designer/record-view-filters.md, docs/memory/platform/system-status-check-rules.md

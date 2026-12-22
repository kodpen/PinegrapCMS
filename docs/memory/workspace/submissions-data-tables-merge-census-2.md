---
name: submissions-data-tables-merge-census-2
description: Census part 2 (2026-12-22): what Submitted Forms and Data tables build twice, what differs and why, the proposal (a way from a form into a table, not one store), what the owner decides
---

## What is one already?
- The Excel writer (`xlsx_write.php`), the CSV formula guard, the list driver (Submitted Forms and the Data list, not a table's grid).

## What is built twice?
- Reading a file: encodings, separator, dates, numbers. `pg_csv_open()`, `pg_submitted_form_import_value()`, `pg_coll_number_value()` against `ws_wtable_import_file_table()`, `_number()`, `_date()`: about 300 lines on the table side.
- A cell changed in place: `pg_list_table_edit.js` (1,300 lines, a mode, F2) and `workspace_wtable_grid.js` (983, a double click).
- A field drawn by its type: `pg_submitted_form_fields_markup()` (541 lines) and a switch of about 140 lines in `workspace_wtables.php`.
- Conditions, four word lists: form list views ("is equal to"), audiences (`pg_audience_operators()`), tables (`ws_wtable_where_operators()`), Submitted Forms ("contains" alone).

## What differs for a reason?
- Store: a form's answers are filtered in SQL and have no row limit; a table's cells are JSON read in PHP, 5,000 rows.
- A visitor writes a submission: spam checks, staff-only fields, payment, quiz, signature, reply, a retention rule, erasure by record. A row is the team's.
- Rights: folders against shares.
- Decided apart: a collection is a form with a flag (`designer/collections-decisions.md`); a reply is a comment row (`workflow/decisions-made-schema-58.md`); no saved views (`decisions-made-schema-71.md`); the Data widget only shows, no page a record (`decisions-made-product-246.md`).

## What differs for none?
- Submitted Forms shows no answer, not even narrowed to one form; its Export has them all.
- 29/10/2026 is read by the site's date order in one import, always day first in the other. The table import keeps the CSV guard's apostrophe (#17663).
- A submission is deleted for good, a row has a bin. A stale save is refused on a row only.
- Look: Edit Submitted Form still has `btn` and `badge`; the row drawer has look A.

## Who else shows such rows?
- Use one of the two: Data widget, Canvas data layer, Today's My tables, dashboard Form submissions, form list and item views (their own SQL).
- Draw their own: a channel's table card (`workspace_table_card.js`), the customer card's Table rows, a collection's Record rows editor (`pg_collection_rows.js`).

## Is there a way between the two today?
- Form into table: only by a flow, "A form is submitted" then "Add a row to a table". The start gives the record's id alone; Read a record gives the text answers as one text, no pick list or date. So a row can hold a link to the submission, not an answer a column.
- Table reads submissions: no. A record link shows a submission's name; a lookup reads tables only.
- On the site: `pg_data.js` on a developer's page; no ready form.

## What is proposed?
- Not one store or screen: the way between serves better.
- 1 (one step): Read a record gives one value an answer once a form is picked, every type but file and signature. Then (small) a ready flow "Form answers into a Data table".
- 2 (one step): one reader of a file's cells in `includes/fn/`: the table side's numbers, the form side's dates and guard.
- 3 (one step): answers as columns of Submitted Forms narrowed to one form, hidden at first, through `pg_submitted_form_export_fields()`.
- 4 (several): the table's Filter box and comparisons for a form's fields, with an SQL twin (`EXISTS`, `data/filter-on-form-data-rows.md`).
- 5 (small): Edit Submitted Form's fields and pills in look A.
- Not proposed: one in-place editor; the gestures differ and both work.

## What needs the owner's word?
- 1: answers copied into a table outlive the form's retention, and an erasure empties only person and record link cells, never a copied name or phone.
- 3 and 4: what the screen shows. The day-first dates in 2. A bin for submissions (schema). 1 to 5 need no schema change.

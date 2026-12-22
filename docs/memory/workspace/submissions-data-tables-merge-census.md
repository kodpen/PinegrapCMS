---
name: submissions-data-tables-merge-census
description: Census (2026-12-22) of a site form's submissions (Submitted Forms) and the Workspace's Data tables: what each side can do, side by side, and the files that build it; the proposal is in part 2
---

## What was counted?
- Two places keep rows people fill in: Submitted Forms (`view_submitted_forms.php`) and Data tables (`workspace_wtables.php`). What is built twice and what to share: `submissions-data-tables-merge-census-2.md`.

## Where does a person enter, and who may?
| | Submissions | Data table |
|---|---|---|
| Way in | menu Forms, dashboard card, bell | menu Data tables, a channel's card, Today |
| Reads | role 0-2, or `manage_forms` in the folders they edit | owner, shares (view, edit), the channel's readers; no role opens one |
| Shares, deletes | no share; whoever manages | the owner, a channel's managers |
| Private field | "Hide from the visitor (staff only)" | none for the team; the site reads only opened columns |

## Which fields?
- Submissions, 12 types: text box, text area, pick list, radio button, check box, file upload, date, date and time, time, e-mail address, signature, information. Kinds over them: rating, scale, table question, ranking, picture; in a collection also number, image, reference, product, page, slug, record rows.
- Data table, 13 types: text, number, money, date (time optional), person, status, checkbox, record link, list, row link, formula, lookup, rollup. One text or number column may be the key.
- Only submissions: files, signature, time alone, required and conditional fields. Only tables: money, person, formula, links between tables, lookups, rollups.

## What does the list do?
| | Submissions | Data table |
|---|---|---|
| Columns | 9 of the record; one form's answers, hidden at first | the table's own, all |
| Filter | 10 record boxes, one "contains" box a field, period, Unread, Not answered, Unpaid | up to 10 conditions, 11 comparisons by type, all or any |
| Search box | form, code, contact, users | none |
| Views | Submissions, Summary | Table, Board, Calendar, Gallery; totals |
| Paging | 100, then "Show more" | 100 a page; 5,000 rows at most |
| Selection | yes: delete, export, apply a value | none in a table |
| In place | Status, Form Editor | 8 types |
| Phone | cards | the grid scrolls sideways |
- Neither groups rows but the Board; neither keeps a view.

## What does one record do?
- Submission: a page (`edit_submitted_form.php`): answers, files, Complete or Incomplete, Form Editor, Reply by e-mail, payment, quiz score; History for collection items only. Deleted for good.
- Row: a drawer: cells, `changed_meanwhile` against a stale save, a stable number, a hand order. No file, reply or history. Deleted into a bin (30 days by default).

## How do rows go in and out?
- Submissions: Import from CSV or a workbook into a form that exists; Export to CSV and Excel, one form at a time. API: 15 `/forms` routes.
- Tables: Import with a preview, guessed types and a match by key, also from a note; Excel and CSV, filtered or all. API: 34 routes.
- Starts: `form.submitted`, `form.paid`; notify mails, bell. A row: added, changed, deleted; no mail or bell of its own.

## How do they reach a public page?
- Submissions: form list view and form item view (a page a record, comments, feed, SEO). Tables: the Data widget (chart, designed rows, JSON) and `data_rows.php` for a developer's page.

## Which code builds each?
- Submissions: 13 PHP files, about 9,800 lines, 166 functions: the five screens, `includes/forms/submitted_form_form.php`, `includes/fn/submitted_form_*.php`, `form_reply.php`, `form_unread.php`, `form_summary.php`. List and quick edit: the shared driver. Store: `forms`, `form_data` (a row a value).
- Tables: 23 PHP files, about 19,500 lines, 463 functions: `workspace_wtables.php`, `includes/workspace/wtable*.php`; JavaScript 5 files, 2,300 lines. The site side: 6 files, 6,000 lines. Store: `ws_wtables` and its columns, rows (JSON cells), shares, bin.

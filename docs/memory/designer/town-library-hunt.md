---
name: town-library-hunt
description: A town library's autumn walked step by step (catalogue, search, reservations, loans in a Data table, reminders, a withdrawn title): what was fixed, read clean, not walked
module: widgets_list_search
---

## What does the walk of a town library cover?
- The Library template on a sandbox, 600 titles from a CSV (289-letter titles, Arabic, Japanese, commas, quotes, ISBNs with a leading 0 or an X), readers with cards and reservations, a Data table of 60 loans with two reminder flows (#20437).
- Meant, no fault: loans, fines and hold queues are no part of the template; a reservation there is a request, never a loan (`design-template-library.md`).

## What was fixed?
- The search box of a record list found several words only side by side in one field: `form-list-search-record-columns.md`.
- "Reserve This Title" opened an empty form for a title over 100 letters: the link kept to what a list filter reads. A page with a form now gets up to 1,000, as its field reads: `record-value-page-links.md`.
- A Workspace link to a form's record read "Catalogue H5U2GP3MCA" and was found by that code alone. It reads the record's Title field (120 letters), the form and the code beside it, and is found by title (`ws_form_ref_name()`, `ws_form_title_search_sql()` in `refs.php`): tags, record link columns, their pickers and downloads. A record without a title reads as before.
- The Forms export broke a cell ending in a backslash: `core/csv-export-trailing-backslash.md`.
- A Data table made from a file offered "3 PCS" or shelf marks of one author ("823 ROW") as money and lost the letters: only a currency of `includes/install/countries.php` or of the site counts (`ws_wtable_import_currency_used()`).
- The record picker of a Data table: the second line and the number of the highlighted row had no contrast in dark; the hint named contact:12 for a column that takes forms only (`ws_wtable_link_hint()`).

## What read clean?
- The import and "Correct existing records" by ISBN and by reference code; the search without accents, in Arabic and Japanese, of `%` and quotes; filters, pages past the end, an unknown title, at 390 px.
- The card request with its file, both mails, the account it opens, My Reserved Titles, another reader's reservation refused, two readers with one title.
- The reminders two days before and one day after the due date (Schedule, Derived value, Read rows, For each, Let people know); a returned book is left out. Filter, Board, Calendar and phone of the loans.
- A title withdrawn with a loan and a reservation open: gone from the catalogue at once, both stay.

## What was left?
- A flow's text prints a choice by its key (`s2`), money in minor units and a record link by its number (`workspace/workspace-flows-row-box.md`).
- Not walked: the card's second paper, the study room, events and holidays (`data/closed-for-a-holiday-hunt.md`, the event hunts), a librarian with a limited role, the chart widget on a page.

Tests: `tests/town_library_hunt_test.php`.

Related: docs/memory/designer/design-template-library.md, docs/memory/workspace/workflow-tables-overview.md

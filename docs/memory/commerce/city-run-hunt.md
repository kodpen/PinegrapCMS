---
name: city-run-hunt
description: Bug hunt of a city run from sign-up to results (2026-12-24, #20108): many places in one order, results imported from a CSV or a workbook and listed on the site; fixed, read clean, left
module: submitted_form_import, sheet_read, list_paging
---

## Which way was walked?
- On a sandbox, in Turkish: three distances as calendar events with a product, places and a form per runner; twelve places in one order; the last two places wanted by two buyers at once; 1,200 results imported from a CSV and from a workbook, listed on the site, a runner's own page.

## What was fixed (#20108)?
- A workbook's finish time came into a text field as `1899-12-30 01:59:07`, one over a day as `1900-01-01 02:10:03`. Now `01:59:07` and `26:10:03`, for every import that goes through `pg_sheet_import_csv()` (`core/import-cell-reader.md`).
- A Time field took `01:59:07` as 01:59 without a word. The line is named now, with the advice to use a Text Box field.
- A visitor who typed `ışık` or `ISIK` did not find `Işık` in a designed form list (`designer/form-list-search-record-columns.md`).
- The same file sent again after Back was imported a second time. It is imported once, and the screen says that an import only adds records and corrects none.

## How should a club keep finish times today?
- In a Text Box field, always with hours and two digits (`00:59:07`, `01:59:07`): the list then sorts them rightly. `59:07` beside `01:59:07` sorts last, as text does. A workbook's time cells arrive in that form by themselves.

## What read clean?
- Twelve names in six alphabets, two of them the same, one with quotes: cart, checkout, receipt, the door's guest list and its file, the orders CSV.
- More places than are left: cut with a notice. An empty required answer is marked under its own runner.
- Two buyers paying for the last two places at once (two and one): one order, the other buyer is told, the count is right.
- The event's calendar file: UTC times, a UID that stays.
- 150 pages of results, ties in their order, filter by distance, search and page links that carry each other; two runners of one name have an address each; a name without Latin letters opens by its reference code; page title and share title name the runner.
- The export of 1,200 results.

## What was left?
- No field for a duration, and no choice of order for the visitor of a list.
- An import does not correct records (`workflow/decisions-made-product-186.md`).
- A name on a placed order is corrected with "Edit the answers" on View Order, so a place can be handed on (`order-line-answers-edit.md`); a return of one of several places asks which when each has its own answers (`order-returns-pieces.md`), but its refund still voids the ticket of the highest unit (`event-tickets-returns.md`).
- The guest file holds names and tickets, not the other answers (birth year, shirt); those are in the orders CSV, one block an order.
- Next year's form copied from this year's shared its widget; since #19170 it has its own (`designer/designed-form-answers-kept.md`).
- Not run: the waiting list, a refund, the early price at midnight, an e-mail to one distance's runners, a card payment; read in the notes of earlier hunts.

Tests: `tests/sheet_read_test.php`, `tests/submitted_form_import_test.php`, `tests/form_list_search_fold_test.php`, `tests/form_saved_once_test.php`.

Related: docs/memory/commerce/event-reservations-hunt.md, docs/memory/ui/submitted-forms-import-hunt.md, docs/memory/commerce/personalised-goods-hunt.md

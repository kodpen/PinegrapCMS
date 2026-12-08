---
name: list-view-excel-export-steps-2
description: Plan list-view-excel-export, steps VX4 to VX6: the typed cells (number, money, date) of the commerce, ERP and remaining lists, what every step checks, the close-out
priority: 6
---

## What do VX4 to VX6 have in common?
- Until a list's row function gives a value, its numbers, amounts and dates are in the file as the text the screen shows. These steps give the values, list by list, with `pg_list_cell_export()` (VX1).
- Only the row function of a list changes: the cell's HTML, the screen, the queries and the sort stay as they are. A value comes from the record the row was built from, never parsed back from the formatted text.
- Columns of kind `number`, `money` and `date`: every one of them on the step's lists either gets a value or is named in the PR body with the reason it stays text (a mixed-currency amount, a text like "3 days ago" with no single moment behind it).
- A date is the record's own moment in the site's time zone; a date without a time is written as a date, not as midnight.
- Each step: a test per list family that builds a row from a made-up record and reads the cell's export value (`tests/list_view_export_values_<family>_test.php`), red first. Then on a sandbox one export per list, opened in a spreadsheet: a sum over an amount column equals the same rows' sum on the site; a date column sorts as dates.

## VX4: which lists?
- Commerce: All Products (`includes/fn/product_list.php`: price, stock, dates), All Orders, All Gift Cards, Commissions and Recurring Commission Profiles (`commission_list.php`), Stock Moves (`stock_moves.php`), Offers, Returns, Subscriptions, Cart Quotes, the marketplace repricing lists.
- All Orders may hold orders in more than one currency: its amounts stay text unless the site has one currency (`list-view-excel-export-file.md`). The PR body says which rule each amount column got.

## VX5: which lists?
- ERP: Accounts, Invoices, Waybills, Cash, Inbox, the account matching lists (`erp_*` of `pg_list_table_printed_lists()`). Read `erp/README.md` first: balances and their sign, the document's own currency.

## VX6: which lists, and what closes the plan?
- The rest: All Pages, All Users, All Contacts, Submitted Forms, the logs (Site Log, Audit Trail, WAF log), the mail and SMS queues, Message sends, Campaigns, Visitor Reports, Bookings, Courses and the other lists of `pg_list_table_printed_lists()`: their date and count columns.
- A check over every server list: `tests/list_view_export_values_all_test.php` walks `pg_list_table_definitions()` and fails on a `number`, `money` or `date` column that neither gets a value nor stands in the test's own list of columns that stay text, each with its reason. The lists printed whole have no table to walk: the PR bodies of VX4 to VX6 list their columns.
- Close-out, as the plan says: the lasting rules to `ui/list-view-excel-export.md`, the line in `ui/list-table-overview.md`, the plan's five files deleted, the changelog line in the PR body.

## What does no step do?
- No import, no record id in the file, no new export of hidden columns, no change to the CSV or to "Export to Excel" in a screen's own menu.
- No per-screen export code: a list that needs something the driver does not give is named to the architect in the agent channel, not solved in its screen.

Related: docs/memory/plans/list-view-excel-export.md, docs/memory/plans/list-view-excel-export-steps.md, docs/memory/plans/list-view-excel-export-printed.md, docs/memory/plans/list-view-excel-export-file.md

---
name: order-report-rows-in-parts
description: Order Report with its orders listed: every group and sum at once, 100 orders first, the others by a button of their group (ids in the button), "List every order" for a print, times
module: order_report_rows
---

## How do the orders of a report reach the screen?
- The groups, their sums and the grand total are worked out over every order of the period and printed at once. No figure is ever added up from the rows on screen.
- The first 100 orders (`pg_order_report_batch()`) stand under their groups. A group cut there has "Show more" and "N left" under its last order; a group after it has "Show orders" in its own row, in the empty Order Number cell. Each press brings 100. A report of 100 orders or fewer prints whole, with no button.

## Why by group, and not as the list scrolls?
- The report is a table of groups. Scrolling through the orders of the first state to reach the second hid the comparison the report is for, and each group row was thousands of rows apart.

## Where do the next orders come from?
- The button holds the ids of its group's orders not listed yet, in the report's order, packed by `pg_order_report_pack_ids()`: 336 KB for 117,000 orders. The panel action `order_report_orders` (`includes/panel/lists.php`) reads at most 100 of them and answers the rows (`pg_order_report_order_row()`, the one place a row is drawn).
- So a press does not run the report again, and the orders shown are the ones the sums counted, also when the period was moved in another tab or the settings are not saved.
- Its right is the screen's: a role below 3 or Commerce reports, else 403. The report shows every order of the shop, so no id is refused by itself. The number is a link only with the commerce right.
- An order changed since the page opened shows its new figures; one deleted since is left out.

## What does a print hold?
- What is on screen, without the buttons, and the line "Not every order is listed here. The sums are over all of them." until every order is listed.
- "List every order" in the table's head opens the same report and period with `&orders=all`: every row in one page, as the report was before. It is left out while the settings came back unsaved from an error, since such a report has no address.
- The Order Report has no file export.

## What did it bring?
- 117,038 orders in 21 states and 252 cities, median of three: the server 7.4 to 1.3 s on MariaDB 10.11, 7.6 to 1.4 s on MySQL 8.4; the page 168 to 1.0 MB. What is left is reading and filing every order for the sums.
- A level with very many names (e-mail address, reference code) still prints a row for each: the groups are not paged.

Tests: `tests/order_report_rows_test.php`.

Related: docs/memory/commerce/order-report-screen.md, docs/memory/ui/report-table-rows.md

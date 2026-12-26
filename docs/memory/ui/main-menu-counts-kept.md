---
name: main-menu-counts-kept
description: How the main menu's To ship and out of stock counts are kept for the whole site for a minute: where, the lock nobody waits on, a failed count, what a page costs, why nothing drops them
module: menu_counts
---

## Who counts To ship and out of stock?
- One request a minute for the whole site: `pg_menu_count_kept()` (`includes/fn/menu_counts.php`, loaded by the two count functions, not by `functions.php`). Before #21214 every session counted for itself: ten people opening a page at once in a shop of 1.00 M orders waited 37 to 41 s each.
- Only a count that is the same for everybody who may see its row goes this way. Out of stock is: its query asks nothing about the person. Forms counts what the person may open and stays in the session.
- The function asks no right and keeps no name: it is called inside the row's gate only.

## Where is it kept?
- In `config_text`, rows `menu_count_to_ship` and `menu_count_out_of_stock`: `form` (the text's version, `PG_MENU_COUNT_FORM`), `count`, `oldest`, `older` (To ship alone: how many are from before the dashboard's window, `dashboard-older-waiting.md`), `at` (counted), `tried` (last begun). A table, not a file: two web servers of one site share it.
- The age is worked out with the database's clock, read in the same query. A moment ahead of it (the clock was set back) counts as long ago.
- A site without the table, or one that cannot write it, keeps the count in the session as before.

## What happens when the minute has run out?
- For To ship no page counts, a request after it does (`main-menu-to-ship-after-page.md`); for out of stock the page does.
- One request takes the lock `pg_menu_<name>_` + `MD5(DATABASE())` with 0 seconds, reads again, writes `tried`, counts, writes the number, gives the lock back. Every other one draws the last number, or none when nothing was ever kept.
- `tried` is written before the count, so a count that fails, or a request that dies in it, is not begun again for a minute. A count that fails leaves the last number and one line in the server log; before, the page ended with "Query failed".
- A server that refuses `GET_LOCK` (null) counts without it.
- A count kept this way runs its query with `pg_menu_count_row()`, never with `db_item()`, which ends the page when it fails.

## What does a page of the panel cost?
- Queries for the two counts, measured on a sandbox:

| Person | In the minute, before | now | When due, before | now |
|---|---|---|---|---|
| Sees Orders and Products | 0 | 2 reads by key | 2 counts | 2 counts, 4 reads, 2 locks, 2 releases, 4 writes (one person a minute) |
| Sees Orders alone (shop switched off) | 0 | 1 read | 1 count | 1 count, 2 reads, 1 lock, 1 release, 2 writes |
| Sees neither | 0 | 0 | 0 | 0 |

- Ten page views at once with the minute run out, 1.00 M orders, MariaDB 10.11: one count of 3.4 s (To ship now in a request after the page), the other nine 0.03 to 0.06 s.

## How old may the number be?
- A minute, as before, and the length of a running count more for the others. A person who has just signed in no longer gets a number of their own but the site's.
- Nothing drops the kept number after an order is shipped or a product restocked: no one place runs after every such write, and in a large shop each drop would make the next page wait for a whole count.

## What still counts per session?
- Forms alone (`main-menu-forms-unread.md`): it counts what the person may open. The dashboard's older orders come with the To ship count since #21359.

Test: `tests/menu_counts_test.php`.

Related: docs/memory/ui/main-menu-to-ship-after-page.md, docs/memory/ui/main-menu-counts.md, docs/memory/commerce/to-ship-count-speed.md, docs/memory/ui/main-menu-products-out-of-stock.md

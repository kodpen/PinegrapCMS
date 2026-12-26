---
name: main-menu-to-ship-after-page
description: No panel page waits for the menu's To ship count: the page draws the last kept number, a request after it counts and fills the pill, the entry and the dashboard's older line; who may ask, what it cost
module: menu_to_ship
---

## Who counts To ship when the minute has run out?
- Not the page: `pg_order_to_ship_menu_count()` gives the last kept number, however old, with `late` beside it, and the Orders row is marked (`data-pg-menu-to-ship`).
- `askMenuToShip()` (`backend.src.js`) then asks `menu_to_ship_count` once, after the page is drawn. A page inside the minute asks for nothing.
- The request checks the token and the Orders row's right, lets go of the session (`pg_session_release()`), and counts with `pg_order_to_ship_menu_count(true)`; the lock and the minute are those of `main-menu-counts-kept.md`, so of ten windows one counts.
- It answers the row's pill, the To ship entry and the dashboard's older line. The markup is one place, `includes/fn/menu_to_ship.php`, for the page and the answer.

## Why did the request end with a 500 while the count worked?
- The older line's window (`pg_dashboard_ops_shipping_scope()`) stands in `widget_9.php`, which only the counting closure loaded. A request given the number another one had just kept called a function that was not there, and the menu kept its old number. The handler now loads the file itself. Code beside a kept count never relies on what the count loads.

## Why?
- One page view a minute waited for the count: 5.8 to 6.6 s with 1.00 M orders on MariaDB 10.11, now 0.5 to 0.7 s; the person's other pages stood behind its session (6.0 s), now 0.4 s. MySQL was not measured.

## What is drawn when no fresh number comes?
- Nothing until the answer comes, when none was ever kept for the site. When the request fails or script is off, the last kept number stays, however old, and the next page asks again; the menu does not say its age.
- A site that cannot write `config_text` gets the count in the session, written back by `pg_session_settle()`.
- An older line that was not drawn is not added by the answer; the next opening of the dashboard has it.

## Who may read the last number?
- Only what shows it: the Orders row, the row of a shop switched off (`shop_owed.php`), the dashboard's older line (`older_waiting.php`). Where a decision hangs on the number, call it with `true`.

Test: `tests/menu_counts_test.php`; the handler with a kept number runs in a process of its own (`tests/helpers/menu_to_ship_kept_run.php`), as the runner has the widget's file loaded.

Related: docs/memory/ui/main-menu-counts-kept.md, docs/memory/ui/dashboard-older-waiting.md, docs/memory/commerce/to-ship-count-speed.md

---
name: stock-locations-read-once
description: pg_stock_locations() keeps the stock locations for at most a second of a request instead of reading them once a line (Pack, Create Order, pick waves); who reads fresh, what drops them
module: stock_locations
---

## Why are the rows kept?
- `pg_stock_locations()` is asked for every order line, mostly for the default location, and read the same few rows each time: a pick wave with 80 lines read them 124 times.
- PR #20939 keeps the rows for the request. One read serves both ways of asking (all, enabled only). They are the definitions only (name, on, default, order, closed to sale): a quantity is never among them and is read as before, under its lock where it has one.

## How old can a kept row be?
- `PG_STOCK_LOCATIONS_KEEP_SECONDS` (one second), then the next call reads again: the general job, a flow and an import go on seeing what somebody else changes.
- The writer reads them fresh, `pg_stock_locations(false, true)` in `pg_stock_change()` and `pg_stock_set()`, and asks which are closed under its lock (`pg_stock_closed_hold()`): it never writes by a kept row.
- What a row up to a second old can do elsewhere: a screen shows the old name; an order or a transfer that starts within that second still picks a location just turned off, or the default of a moment ago, as one that came a second earlier would.

## What must a new writer of stock_locations do?
- Call `pg_stock_locations_forget()` after the write, after the commit or rollback when there is one. `pg_stock_has_locations(true)` does it too. `tests/stock_locations_read_once_test.php` finds a file that writes the table and does neither.
- The writers today: `pg_stock_location_add()`, `pg_stock_locations_save()`, `pg_stock_location_set_closed()` (the API's too). No code deletes a location.
- A test that changes the table past the modules drops the rows itself (`PgTestOneLocation::place()`).
- An answer without rows is not kept: a failed read looks the same.

## What did it change?
- Queries on a sandbox with 5 locations, 41 orders and 80 lines; CPU ms in brackets. With 1 location the figures are the same within 3 queries.

| Screen | Before | After |
|---|---|---|
| Pack, queue | 77 (15) | 36 (14) |
| Pick wave | 193 (23) | 70 (18) |
| Print pick list | 182 (17) | 59 (13) |
| Create Order, the 35th product added | 198 (174) | 89 (166) |

- With one line each: 1 to 7 fewer. Pick waves (40), Products (51) and Site Settings, Commerce (223) are as they were, stock history 24 to 23.

Related: docs/memory/commerce/stock-locations-overview.md, docs/memory/commerce/stock-locations-closed.md

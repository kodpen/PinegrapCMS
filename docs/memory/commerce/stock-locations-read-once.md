---
name: stock-locations-read-once
description: pg_stock_locations() keeps the stock locations for at most a second of a request instead of reading them once a line; who reads fresh, what drops the kept rows, how old a row can be
module: stock_locations
---

## Why are the rows of stock_locations kept?
- `pg_stock_locations()` is asked for every order line, and read the same few rows each time: Pack with 45 orders asked 178 times (census: `panel-commerce-speed-census.md`).

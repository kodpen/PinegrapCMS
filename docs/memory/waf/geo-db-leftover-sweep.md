---
name: geo-db-leftover-sweep
description: A location database refresh first sweeps data/geo of what a stopped refresh left: downloads, temporary meta files, pairs meta.json does not name (#16243)
module: geo
---

## What does a refresh remove before it downloads?
- `pg_geo_db_sweep($dir, $meta)` (`includes/fn/geo.php`), called by `pg_geo_db_refresh()` under `refresh.lock`: every `download-*.csv.gz`, every `meta-*.json` and every `country-*.dat` that the current `meta.json` does not name as `file4` / `file6`. With no database (`$meta` null) every pair goes.
- Kept: `meta.json`, `attempt.txt`, `refresh.lock` and the current pair.

## Why?
- A refresh cut off by a time limit or a killed job never reached its own clean-up: the download (megabytes) and a half-built pair stayed for good. On a host that stops every attempt (`set_time_limit()` disabled, a short limit), the general job tries twice a day, so `data/geo` grew without end (#16243).

## Is it safe while requests read the database?
- The lock keeps a second refresh from writing at the same time. A request reads only the pair `meta.json` names; an older pair still open on Windows fails to delete and goes at the next sweep.

## Tests?
- `tests/geo_test.php`: `test_geo_db_sweep_removes_leftovers_of_a_stopped_refresh`.

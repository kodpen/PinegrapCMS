---
name: geo-db-audience-country
description: The location database is fetched for a page or shared component carrying an audience condition on the visitor's country (#13781): the cheap tree check and when the general job reads it.
module: geo
---

## Why does an audience condition on the country fetch the database?
- `__audience_country` (`designer/audience-conditions.md`) reads `pg_geo_country_code()`. Without Cloudflare or a server module that answer comes only from the site's database under `data/geo/`.
- Before #13781 only settings asked for it (language redirect by location, the firewall's country restriction, an enabled market), so on a site without those such an element never showed: the country was always ''.

## How is a design that reads the country found?
- `pg_geo_db_design_reads_country()` (`includes/fn/geo.php`): one `LIKE '%\_\_audience\_country%'` over `pg_page_tree_sql_expr()` for pages outside the recycle bin, then one over `shared_components.tree_json`; each `LIMIT 1`.
- The token is kept in the tree as the condition's text. A tree that names it elsewhere only costs a monthly download.

## When is the check read?
- `pg_geo_db_due()` → `pg_geo_db_due_by($needed, $current, $tried_recently, $design_reads)`, pure but for the callable.
- No fetch when the copy is this month's or an attempt was made in 12 hours (`attempt.txt`); a setting that needs it decides alone; only then are the trees read. So the general job reads them at most about twice a day while the database is missing or stale, never on a tick that would not fetch.
- Saving a design does not fetch: the next due tick of the general job does.

## What does a page show until the database arrives?
- The country is '' and the page cache keeps the empty-country copy; once the database answers, a visitor's country gives a copy of its own (`pg_audience_cache_key()`).

## Tests?
- `tests/geo_test.php`: `test_geo_db_due_by` (the trees read only when a fetch would be due).

---
name: page-cache-invalidation
description: Which writes make every page the file cache keeps old (PR #1402): the generation number, the request, panel, MCP and announce rules, what waits for the TTL
---

## How are stored pages made old?
- `pg_page_cache_mark_dirty()` registers one shutdown call that raises `config.page_cache_generation` (2026.11.0, 11.0.29) when the status is < 400, also while the page cache is off: the kept sitemap.xml follows the same number (`visitors/sitemap-cache.md`). The router reads the number from the config row it reads anyway and looks in `g<generation>/` only (`page-file-cache.md`).
- Raised directly: `pg_page_schedule_run()` when it moved a page; `pg_record_live_run()` (`record-live-time.md`); `pg_gsc_link()` right after writing the verification code, since Google reads the home page within that request (#4852); the settings save when the TTL changes; `pg_purge_caches()` (sets the folder aside too).

## Which requests mark it?
- `init.php` after `waf_run('init')`, `pg_page_cache_request_dirties()`: a non-GET/HEAD/OPTIONS request of a signed-in user or an `integration.php` client. Not `page_view.php`, `api.php`, `chat.php`, `software_update_check.php`, `workspace*`, `mcp.php`, OAuth: they poll or answer reads with POST; nor `wishlist.php` (a script fills the hearts in) and `stock_notify.php` (no page shows a request).
- Nor a customer's cart and checkout, which mark what they change themselves (`page-cache-customer-posts.md`).
- Not the API's `POST /batch`, which only reads (`pg_page_cache_api_path_reads()`, `api/api-batch-reads.md`), nor an API rehearsal, `X-Dry-Run` (`pg_page_cache_api_rehearsal()`).
- `api.php`, `pg_panel_dispatch()` → `pg_page_cache_panel_dirties($action, $entry, $request)`: write rows of content, designer, commerce, shared component, explorer and record edit in place (`record_edit_save`, `record_edit_publish`, from #13730), never a `public` row (cart, shipping lookups, `eo_tax_totals`, which emptied the cache on every visitor's address change). Not the bare `write` flag: dashboard and notification polls are write rows too.
- `designer`, `designer_file`, `shared_component` (`sub_action`) and `file_explorer` (`type`) carry reads, polls and writes on one row; they count only for a sub-action in the `dirty` list of `pg_page_cache_panel_sub_actions()`. The editor's heartbeat runs every 20 s.
- `tests/page_cache_test.php` reads every top-level `case` of those handlers and fails while one is in neither list: a new sub-action is sorted on purpose.
- `mcp.php`: every tool call is a POST. The send hook of `pg_mcp_route_run()` (behind tool calls, resource reads and prompts) asks `pg_page_cache_mcp_dirties()`: the route's method writes, not a dry run, answer 2xx. Most API resources announce nothing, so the listener alone would miss them.
- `pg_announce()` of `page.*`, `product.*`, `product_group.*`, `file.*` (`pg_page_cache_announce_dirties()`): reaches the Workspace and any other announcer.
- `ws_change_write()`, a Workspace proposal applied: `pg_page_cache_ws_change_dirties()` lists the kinds pages show. Not drafts, new products, review dates, redirects, bookings, campaigns, commissions. Every `ws_change_write_*` in `includes/workspace/` must be sorted (the test reads them all).
- A product that sells out in any sale (checkout, counter, marketplace), one a cancellation puts back on sale, a bundle turning either way (`commerce/sold-out-and-back-hunt.md`), a date, a pre-order or an offer used up, any cancellation or refund (`page-cache-customer-posts.md`); not every stock decrement, which would empty the cache with each sale.

- The open offers' prices changed since the general job's last tick (`commerce/offer-prices-look.md`).

## What waits for the TTL?
- Stock counts after a sale, a Workspace stock change or file save (`workspace_file_save.php`), a guest's form records, legacy GET writes with a token.

## What over-invalidates?
- Every other POST of a signed-in member (forms, comments, bookings, the profile): fewer hits, never wrong. A failed MCP write is not 2xx inside, so it does not count.

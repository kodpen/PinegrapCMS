---
name: bug-hunt-areas-waf-log-list
description: Bug hunt of the Firewall Log screen's events list (view_waf_log.php, waf_log_list.php, 2026-12-06): the three faults fixed, what was read clean and what was left
module: waf_log_list
---

## Which area was hunted?
- The Firewall Log screen (`view_waf_log.php`) and `includes/fn/waf_log_list.php`: the filters, the summary, the events on the list table driver, paging, sorting, the masked request address, the `list_table_rows` source and the screen's gate. Earlier hunts: `bug-hunt-areas-waf-rate-limits.md`, `bug-hunt-areas-list-table-quick-edit.md`.

## What did it fix?
- The toolbar search was cut at 200 bytes, inside a Turkish character, and a byte that is no UTF-8 character passed as sent. The field then printed empty (`h()` gives '' for invalid UTF-8), the list's `data-pg-list-params` JSON failed, and the `/u` word split in `pg_list_search_terms()` found no word, so the summary and the list showed every event of the period. `pg_waf_log_list_filters()` now replaces bad bytes and cuts 200 characters (`test_waf_log_list_filters_keep_utf8`).
- The category filter had no ActivityPub Inbox (`activitypub`, the inbox's refusals) or System (`system`, the database outage line) entry: those rows were reachable only under All categories, and a link with either category fell back to all (`test_waf_log_list_categories_cover_written`).
- The search field's markup ended in `placeholder="…""/>`.

## What was read clean?
- The gate: the screen's `validate_area_access($user, 'manager')` (role <= 2) and the source's role check agree; the rows action rechecks the filters with `pg_waf_log_list_filters()`.
- The Release, Allow, Clear Log and Clear Reports forms: token, redirect to the filtered view, Release from Settings landing there.
- The summary's `SUM(hit_count)` cards and ban split, the empty and no-match lines, the sort menu keeping the filters, the masked Request cell.

## What was seen and left?
- Ties in the list break on `id desc` whatever the first level's direction: the source sets no `id_order`, and setting it from the kept sort would change the cursor's sort key after a heading click (the rows action applies the click after building the source), restarting the list. A fix belongs in the driver (`list_table.php`).
- The search reads the stored `request_url`, so a row stored before masking (#11778) is still found by its credential value though it shows `*`; such rows age out with the log's keep period.
- A row's `last_seen` moves on each folded hit, so a row can move between batches while the list is paged by the time column.

Related: docs/memory/ui/waf-log-paging.md, docs/memory/workflow/bug-hunt.md

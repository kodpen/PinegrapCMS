---
name: page-experiments-prefetch
description: A browser prefetch of an experiment page or a goal page counts nothing while drawing; a signed experiment-only beacon counts the view and the page goal once the page is shown (#16197)
module: experiments
---

## What is a prefetch?
- `pg_request_is_prefetch($server)` (`includes/fn/speculation.php`, pure): "prefetch" in `Sec-Purpose`, `Purpose`, `X-Purpose` or `X-Moz`. The one check, used by the 404 log and the experiments; it replaced `pg_not_found_log_is_prefetch()`.

## Why is a prefetch not counted while drawing?
- The speculation rules block (`speculation-prefetch.md`) fetches a menu link on hover; the click may never come. Before #16197 such a fetch counted the experiment page's view and a page goal, and a variant that moved or reworked the link leaned the comparison.

## When is the count left to a beacon?
- `pg_experiment_counts_deferred($prefetch, $joined, $has_bucket, $key)` (pure): a prefetch, something to count (the request joined the page's experiment, or it carries `pg_exp` where a page goal could count) and a non-empty `ENCRYPTION_KEY`.
- Otherwise `get_page.php` counts while drawing, as before; with an empty key no beacon can be signed, so a prefetch still counts.
- On a prefetch the bucket is still drawn and `pg_exp` sent: the body is that variant's.

## What does the beacon carry?
- `pg_page_cache_beacon_payload(pg_experiment_prefetch_beacon_view($page_id, $served))`: the page, `exp_id` and `variant_id` (0 for a goal page with no experiment of its own) and `exp_only` = 1, signed as the page cache beacon.
- `get_page.php` adds it after `pg_page_cache_store_page()`, so a stored copy carries only its own usual beacon, never both.

## What does page_view.php count from it?
- The experiment view (`pg_experiment_beacon_view()`, as for a cached copy) and the page goal, then it ends before visitor tracking and the record view: the prefetch was counted as a page view and session when drawn (decision #3184).

## When does the beacon post?
- When the page is shown: a prefetched document runs no script until it is opened. The script (`pg_page_cache_beacon_inject()`, the cached copy's too) also waits while `document.prerendering` is true and posts on `prerenderingchange`.

Tests: `tests/experiments_serving_test.php`, `tests/not_found_log_test.php`, `tests/page_cache_test.php`.

Related: docs/memory/designer/page-experiments-serving.md, docs/memory/visitors/experiment-goals.md, docs/memory/platform/speculation-prefetch.md, docs/memory/visitors/page-view-beacon.md

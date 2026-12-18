---
name: page-experiments-hunt
description: The bug hunts in page experiments (A/B tests) (2026-12-11 #15110, 2026-12-18): what was fixed, what was read clean, the issues opened, what is left
module: experiments
---

## Which area was it?
- The Experiments sheet (`page_experiments.php`, `includes/fn/experiments_sheet.php`), the results screen (`experiments.php`, `includes/fn/experiments_results.php`), serving and goals (`includes/fn/experiments.php`, `get_page.php`, `get_page_content.php`, `page_view.php`, `custom_form.php`, `pg_order_complete()`), the router's part read in `includes/fn/page_cache.php`, and the API (`includes/api/resources/experiments.php`).

## What was fixed?
- A variant draft binned after its experiment ended showed its parked name (`pgbin_<id>_<name>`) on the sheet, with an Edit link to the binned page, and on the results screen. Both now say "The variant draft is in the Recycle Bin." (`pg_experiment_page_binned()`, pure, by the prefix under the draft's own id).
- The API gave the parked name for a binned live page and a binned variant: `api_experiment_page_name()` strips the prefix (`pg_experiment_live_page_label()`), null for a deleted page.
- 2026-12-18: the results screen and the API called six visits (3 of 3 against 0 of 3, p 0.014) "behind, and the difference is unlikely to be chance". `pg_experiment_significance()` now calls a result significant only when each version expects at least 5 conversions and 5 non-conversions at the pooled rate (`min(views) * min(goals, views - goals) >= 5 * views`); below it, needed is at least `ceil(5 * views / min(goals, views - goals)) - min(views)`.

## Which issue was opened?
- #15113 (fixed): the goal "A form is sent" never counted a Custom Form widget that shows an existing form, since the widget posted only that form's own page id. The widget now also posts the drawing page (`visitors/experiment-goals.md`).

## What was read clean?
- The weighted draw, the bucket cookie (parse, format, goal marks, resend after the cache strips Set-Cookie), the exclusions, the body swap and the per-variant cache copy with its private headers; views drawn and from a copy's beacon counted once (the beacon is only in the stored body; a stale copy is drawn by the lock holder only).
- Goals: the once-a-day mark, the rate limit, the click script and its `xg` post, the page goal on a drawn page and a beacon.
- The z-test, p, needed views, the verdict kinds and sentences, the daily series and the chart range.
- The sheet's form check, set-up, moves with the status in the UPDATE, delete, Publish the winner through the page save, the holds; the results screen's buttons for a page that left the site; the API's moves, dry run and 409s.

## What is left?
- The cookie keeps 20 pairs and drops the lowest ids, ended experiments' pairs included: a visitor holding 20 newer pairs who opens an older running experiment draws again on every visit. Rare; not changed.
- A beacon payload is signed but replayable: a script that is not flagged automated can raise a variant's views (goals are rate limited, views are not), as with the page views of visitor tracking.

Related: docs/memory/designer/page-experiments-model.md, docs/memory/designer/page-experiments-sheet.md, docs/memory/ui/experiments-screen.md, docs/memory/api/api-experiments.md

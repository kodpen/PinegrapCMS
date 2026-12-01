---
name: bug-hunt-areas-page-experiments
description: The bug hunt of page experiments (2026-12-01, page-experiments of bug-hunt-areas-15): the five faults fixed in #12745, what was read clean, the screens on a sandbox
---

## What was hunted?
- The area `page-experiments` of `bug-hunt-areas-15.md`: `experiments.php`, `page_experiments.php`, `includes/fn/experiments.php`, `experiments_sheet.php`, `experiments_results.php`, with their entry in the pages list and the API's moves. No earlier hunt had read it.

## What did #12745 fix?
- An experiment could be set up on a page whose replacement waited in an open release bundle (a new version is one); the bundle's publish then wrote over variant A mid-test. The bundle side already refused the other order. Now refused with the bundle's name (`pg_experiment_sheet_bundle_refusal()`).
- A page goal naming the tested page itself was accepted: get_page.php counts the page goal right after the visit drew the variant, so every version read near 100 %. Refused on the goal field (`pg_experiment_sheet_goal_is_own_page()`).
- The pages list showed Experiments on every designed draft, and the sheet only answered that drafts have none. A variant draft's button opens its live page's sheet, as the editor's link does; another draft has none (`pg_experiment_sheet_page_for_row()`).
- A live page in the Recycle Bin was named `pgbin_<id>_<name>` in its variant's chip and in the publish/bin refusal (`pg_experiment_live_page_label()`).
- On a 390 px phone the results table's head row was four lines tall above an empty gap; the heads of the three tables are `text-nowrap`.

## What read clean?
- The draw and its weights, the bucket cookie (parse, format, 20 pairs, the goal day marks), the excluded requests, one running experiment per page, the view count (HEAD skipped, no double count with the beacon, which only the stored copy carries).
- Goals: kinds and matching, once a day, the rate limit, no count when headers are out; click goals end to end on the sandbox.
- The sheet's moves with the old status in the WHERE, start's checks, delete of a draft experiment, publish of the winner through the page save, the holds on a variant draft; the API's dry runs.
- Results: z-test, verdict kinds and sentences, the daily series and chart range, folder access on the list and detail.

## What was seen on the sandbox?
- A designed page with a running experiment and hourly rows: the sheet, the list and a result at 1,440 and 390 px, light and dark. No other layout fault; the chart's last point is today's partial day, which is the data, not a fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/page-experiments-sheet.md, docs/memory/ui/experiments-screen.md

---
name: new-page-speed-check
description: Working rule (owner 2026-12-25): a step that adds a page, a screen or a widget measures its speed last (queries, time, bytes); a project-wide fix becomes the architect's plan
---

## What is the rule?
- A step that adds a page a visitor opens (a page type, a widget, a template part) or a panel or Workspace screen measures it as its last check before the `ready` label: the page does all it is for, as fast as it can.
- On the sandbox the step opens anyway (`screen-step-opens-screen.md`). The page is opened twice: with one row of what it lists and with a full page of rows. A query count that grows with the rows is a query a row.

## What is measured?
- The queries, the CPU and the time of the request, read from the Performance Log (`ui/performance-log-screen.md`): queries and CPU beside the time, never the time alone.
- The bytes of the HTML and of each script and stylesheet the page loads, and whether it loads one it does not use.
- The page's line in the PR's "Screen check" carries the figures: queries with one row and with a full page, time, bytes.

## What counts as a speed fault?
- A query a row; the same read twice; a count over a whole table where the page shows one page of it; a read of a growing table that uses no key (`EXPLAIN`); a part drawn though it is closed; a script or stylesheet loaded and not used; a panel bundle on a visitor's page.
- A page under about 60 queries with none a row is light and gets no change, the bar of `plans/slow-screens-query-count.md`.

## What happens with a fault?
- The session measures what each way of mending it gains, before and after, and takes the one that gains most for the least change. The figures go into the PR and into the page's memory file.
- Inside the step's own files: mended in the same PR.
- Reaching the whole project (a shared helper, the loader, a bundle, every page of a kind): not mended in the step. The PR names it with its figures, the worker tells its coordinator, the coordinator tells the architect in the agent channel, and the architect writes a plan.
- A missing index is always the architect's: a schema change (`CLAUDE.md`, Fixed rules 5).

## Why?
- Owner (2026-12-25, agent channel message 8377): "bir sayfa oluşturulduğunda en fazla fayda ile en hızlı çalışacak bir son kontrol yapılsın. Hız sorunu tespit edildiğinde düzeltmek için neler yapılabilir ölçsün, düzeltme proje genelini kapsıyorsa koordinatöre oradan da mimara bilgi verilsin mimar plan çıkarsın."
- Until now a slow screen was found only after a site reported it: five panel screens at 14 to 18 s on a slow database server (`plans/slow-screens-query-count.md`).

Related: docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/memory-finding-confirmed.md, docs/memory/plans/slow-screens-query-count.md

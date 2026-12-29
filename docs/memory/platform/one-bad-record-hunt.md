---
name: one-bad-record-hunt
description: Bug hunt of jobs, imports, feeds and bulk actions where one broken row stopped the rows after it, came again at every run or was left out without a word (2026-12-29)
module: cron
---

## Which lists went on past a broken row, and which did not?
- Being read: the scheduled jobs, the imports, the feeds, the campaigns, the syncs and the bulk actions.

Related: docs/memory/platform/job-scripts-hunt.md, docs/memory/designer/search-index-run-failures.md

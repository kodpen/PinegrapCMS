---
name: pg-db-keeping
description: pg_db_keeping() keeps the answers of repeated reads while a page draws: where it may stand, the places that use it, the limit of kept answers, what the raw write test sees
module: core
---

## Where may pg_db_keeping() stand?
- Only around the drawing of one page a person opens, the save of that same request included. Never in a job, a cron pass, a webhook or payment message, order completion, an import or export, a flow, an API route that writes, or a loop over records that a page does not bound.

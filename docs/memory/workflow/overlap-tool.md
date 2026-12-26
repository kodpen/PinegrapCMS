---
name: overlap-tool
description: tools/overlap.php: which open PRs a job or a PR would meet, by file, issue, plan step and function signature; run before a job starts, before the ready label and before a train
---

## When is it run?
- Before a job starts, by the coordinator: `php tools/overlap.php --files=<path,path> --issue=<n>`; `--step="[plan:x] AB1"` for a plan step.
- Before the `ready` label, by the worker: `php tools/overlap.php --pr=<n>`.
- Before a train is built, by the merging session: `php tools/overlap.php --all`.

## What can it not see?
- A changed meaning without a changed signature: a function that returns something else, or reads an argument another way, meets nobody here.

Related: docs/memory/workflow/claim-work.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/merge-train.md

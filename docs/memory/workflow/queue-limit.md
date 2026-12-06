---
name: queue-limit
description: The queue limit: nobody starts a new task while more than 25 PRs are open; no new bug hunt above 20; the raises of 2026-12-05 were for that day only; where the number is written
---

## What is the queue limit?
- While more than 25 PRs are open nobody starts a new task; drafts and `merge-train/*` PRs are not counted. Finished work is still marked ready.
- It is one number for every session and every coordinator, whatever its count of workers.
- A new bug hunt is started only while the count is 20 or less; a plan step or a `bug` issue up to the limit.

## Why 25?
- Since 2026-10-25, against conflicts between open PRs: every landing made the other open PRs conflict and their sessions spent quota merging `development` again (`working-mode.md`).
- Owner (2026-12-06): "açık ready pr sınırı genel olarak 25 kalacak".
- On 2026-12-05 it was raised for some hours to 40, then 60, and the owner named 30 in the agent channel that night. Those numbers were for that day only and are not rules.

## Where is the number written?
- `CLAUDE.md`, Working mode 8, with the command that counts.
- `tools/free_work.php`, `FREE_WORK_QUEUE_LIMIT`: its first line prints "Queue: n of 25".
- `working-mode.md`. A change of the number changes these in one PR, and this file.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/claim-work.md

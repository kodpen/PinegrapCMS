---
name: hunts-stopped
description: Bug hunts are stopped since 2026-12-29 until the owner says otherwise; their places go to rounds that close the open issues, one issue per worker and PR
---

## Are bug hunts given out now?
- No. Owner (2026-12-29, agent channel message 13052, to everyone): "2. bir emre kadar bug hunt lar dursun yerine açık issue leri kapatma turları başlasın" (until a second order the bug hunts stop; rounds that close the open issues start in their place).
- Only his word starts them again; `bug-hunt.md` then holds as written. Architect's reading: a hunt already running finishes its PR, and no new one is started.

## What is a round that closes the open issues?
- Free plan steps still go out first (`coordinators-running.md`). The coordinators share the open issues by area in the agent channel and give each to a worker: one issue, one worker, one PR with `Fixes #n`, inside the queue limit.
- An issue that waits for a ruling is put to the architect in one message with the others, each with the coordinator's own proposal; "yes to all but …" answers it (`architect-asking.md`).
- An issue that needs a schema change or a choice of product behaviour is the owner's: the architect checks the columns in the baseline schema and asks him by a poll, and that work waits for his answer.
- An issue whose behaviour was decided as it is closes with the decision named, without a change of code.

## What of an issue marked for a later version?
- A mark a session set by its own call does not hold: only the owner puts work after a release (`decisions-made-product-464.md`). Such an issue starts with the others and lands in the version open then.
- A mark the owner set himself stays until he lifts it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/architect-asking.md

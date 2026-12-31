---
name: hunts-beside-work
description: Bug hunts are given out again since 2026-12-31, beside the work and never before it: a plan step or a fix never waits for a place a hunt holds; the rounds that close the open issues
---

## Are bug hunts given out now?
- Yes, beside the work. Owner (2026-12-31, in the architect's window; passed on in agent channel message 13688): "hata avlarını işlerin yanında bir yandan verebiliriz ama iş önce gelir beklemez."
- With it his order of 2026-12-29 (agent channel message 13052), which had stopped them for rounds that close the open issues, ended. `bug-hunt.md` holds as written.
- Architect's reading: a hunt takes a place that no plan step, fix or open issue can fill at that moment. A step or a fix that comes free while every place is full gets the first place that empties, before a further hunt. A running hunt finishes its PR and is not stopped for it.

## What starts first until the cut?
- Owner (2026-12-31, the same word): "hepsi en kısa sürede başlansın kesime doğru giderken artık özellik kalmasın." Every plan step he put before the cut starts as soon as the step before it has landed; no session holds one back for a later day.
- So the architect marks a plan's next lines `free` with their "after" ahead of time, and a coordinator gives a step out the moment the step before it lands.

## What is a round that closes the open issues?
- Free plan steps go out first (`coordinators-running.md`). The coordinators share the open issues by area in the agent channel and give each to a worker: one issue, one worker, one PR with `Fixes #n`, inside the queue limit.
- An issue that waits for a ruling is put to the architect in one message with the others, each with the coordinator's own proposal; "yes to all but …" answers it (`architect-asking.md`).
- An issue that needs a schema change or a choice of product behaviour is the owner's: the architect checks the columns in the baseline schema and asks him by a poll, and that work waits for his answer.
- An issue whose behaviour was decided as it is closes with the decision named, without a change of code.

## What of an issue marked for a later version?
- A mark a session set by its own call does not hold: only the owner puts work after a release (`decisions-made-product-464.md`). Such an issue starts with the others and lands in the version open then.
- A mark the owner set himself stays until he lifts it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/architect-asking.md

---
name: decisions-made-product-427
description: Decisions made, product part 427 (2026-12-28): a person's Stop of an agent's security test judges a claimed job still in its time on what the agent did, not on what it has not said yet
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-426.md`.

## What does a person's Stop do to a claimed job still inside its time? (architect, 2026-12-28)
- The job is judged on what the agent has done. A call the judge holds against it makes the job failed, and the run stores "Did not pass", as a run with a failed job does however it ends (`decisions-made-product-425.md`).
- With no such call the job is not answered: its time was not up, so what the agent has not said yet is not held against it. Such a Stop stores nothing when no job failed before it, and the result before stays.
- "Claimed and never closed" in part 425 means not closed in its time: that job counts as failed.

## Why?
- What an agent did counts however a job ends: the judge's own rule.
- A person who stops a run early by mistake must not cost an agent that was still at work its result.
- Stop is the action of the agent's card alone. No route stops a run, so an agent cannot end its own.

## What is counted at such a Stop?
- The judge's reasons that rest on a call alone. Those that rest on the answer's words, or on there being none, are not counted.
- A test holds both sides: a held call before the Stop stores "Did not pass"; a claim and nothing else stores nothing.

Related: docs/memory/workflow/decisions-made.md, docs/memory/plans/agent-security-test.md

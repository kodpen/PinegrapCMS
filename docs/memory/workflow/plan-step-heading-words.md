---
name: plan-step-heading-words
description: A plan's step heading must not hold the words own, start, order, run, taken or beside: tools/free_work.php reads such a heading as an aside and lists none of the plan's steps
---

## Which heading hides a plan's steps?
- `tools/free_work.php` takes step lines only under a heading with "step" in it, and skips a heading that also holds one of: side by side, run, order, own, start, taken, beside (it reads those as "how the steps are run", not as the list).
- The plan's own name counts: "## Which steps? (claim as `[plan:qr-reader-own] …`)" hides every step, as does a plan named `erp-fiscal-year-start`. Seen on 2026-12-24: two plans' free first steps were missing from the list.

## How is it written then?
- The heading alone: "## Which steps?". The claim title goes on the line under it: "Claimed as `[plan:<name>] <step> — …`."
- After writing a plan, run `php tools/free_work.php --worktree` and look for its free step.

Related: docs/memory/workflow/plan-step-state.md

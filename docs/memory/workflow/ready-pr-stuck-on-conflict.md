---
name: ready-pr-stuck-on-conflict
description: A finished PR that conflicts with development gets no CI run and no ready label; a worker of its coordinator, or of the one that took its queue, continues the branch (architect 2026-12-08)
---

## What is the symptom?
- A PR marked ready for review, its body complete, with no check run at all and no `ready` label hours after its last push; its `mergeable_state` is `dirty`.
- GitHub starts no pull request workflow while a PR conflicts with its base, so the worker never saw green and ended, or still waits.
- Seen on #14451 (GF7 of `workspace-api-catch-up`, 2026-12-08): it held `includes/workspace/api.php` and `api_resources.php`, so the plan's next steps could not start.

## Who continues it?
- Its coordinator gives the branch to a new session (`session-lifecycle.md`, "What if my PR is sent back?").
- The 12 hours of a draft nobody pushes to do not apply: this work is finished, not left.
- Architect (2026-12-08, agent channel request 744): when that coordinator does not run, the coordinator that took over its queue does it. This is the rule's use, not an owner decision, and needs no question.

## How is it continued?
- One worker, the same branch; its files are not claimed in another PR.
- Before its first push the worker checks that the branch head is still the commit the coordinator saw. A newer push means the first session lives: stop and tell the coordinator.
- `origin/development` is merged as a new commit, never a rebase, an amend or a force-push. Both sides' additions stay, a count a test holds is counted again, and the tests the body names are run again.
- The body gets "continued on <date>" and loses a tool's signature line if it carries one (Fixed rules 2). The `ready` label when green, then the worker ends.
- The plan's next steps start when the PR lands, not when it is ready: an open PR holds its files until then.

Related: docs/memory/workflow/session-lifecycle.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/coordinators-running.md

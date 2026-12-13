---
name: architect-open-prs
description: The architect's docs-only PRs are not held to one open PR at a time (2026-11-19), and the architect follows no PR to its merge (2026-11-29)
---

## May the architect hold more than one open PR?
- Yes, for its docs-only PRs (plans, decision records, working rules). Each branches from `development`, never from another of its branches, and touches no file an open one of its own touches.
- `CLAUDE.md` Working mode 1 (one open PR per session) stays for every session that writes product code.

## Why?
- Architect (2026-11-19): during the week's pause its PR #10352 waited labelled `ready` with the merging session closed, and it held a plan the owner had just asked for back until the next week. The owner, told so: "kuralı boşver sen mimarsın."
- A docs-only PR lands alone, outside the trains; a plan that waits a week costs a coordinator its next work.

## Does the architect follow a PR to its merge?
- No. Owner (2026-11-29): "pr takip etmeyi bırak sen mimarsın, ihtiyaç olursa kanaldan sana haber verirler."
- It labels its own PR `ready` when its checks are green and leaves it there. It sets no wait on the merge of its own PR or of a worker's, and promises nobody word of a landing.
- In a turn it already has it still reads the open PRs once and names the merging session for a ready PR left waiting (`ready-pr-waits-merger.md`).
- Why: each wait woke the session to read a PR's state and spent the account's quota. The merging session writes every landing in the agent channel, and a session that needs the architect names it there.
- Symptom: on 2026-11-28 three waits ran at once (a plan's checks, its merge, the merge of the fix for bug #12342), and a rule PR waited for the plan's merge although the rule above already let it open.

Related: docs/memory/workflow/architect.md, docs/memory/workflow/working-mode.md

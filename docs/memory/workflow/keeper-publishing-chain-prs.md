---
name: keeper-publishing-chain-prs
description: Until KP4 of the plan site-keeper-publishes-alone has landed, a PR of that chain may start from the head of the ready PR it stands on: the conditions, what the merger checks, why
---

## What is allowed, and for which PRs?
- Architect (2026-12-28): a PR titled `[plan:site-keeper-publishes-alone]`, and a step of `plans/site-keeper.md` that one of them stands on, may branch from the head of the open PR it stands on instead of waiting for its landing. Its checks then run while the parent rides its train.
- For this chain alone, until KP4 has landed. Every other PR branches from `development` and waits for the step before it (`working-mode.md`). The close-out step KP6 deletes this file.

## On which conditions?
- The parent carries the `ready` label, so nobody pushes to it again; never a draft or an unlabelled PR. Two parents: both carry it, and the child merges their heads. A child that carries `ready` may be a parent in turn.
- The first line of the child's body is "Stands on #n at <head>", one for each parent. The size limit counts the child's own lines; its checks read the parent's files too.
- The tries with a planted order stay as the plan has them.

## What does the merger do?
- Before every push of a train a check reads those lines and the commits themselves: a child whose parent's head is not already below it in the train, or that brings the commits of another open PR unasked, stops the push (merger, 2026-12-28).
- A parent that leaves a train takes its children out with it: the merger names them in the agent channel and takes their label off. They go back to draft, and their coordinator gives each to a worker who merges the mended parent's head, never `development`.

## How is a child made and pushed?
- From the parent's head alone, never from a merge of the parent with `development`.
- Before each push: `git fetch origin development && git merge-base --all origin/development HEAD`. One line: push. Two or more: merge `development` once, then push.
- After its parent has landed GitHub may call a child "dirty" while `git merge` with `development` is clean; the merger goes by git.

## Why?
- The rule against a branch on an open PR is there for quota: every merge made open PRs conflict and each session merged again (`working-mode.md`). The owner said on 2026-12-28 that quota does not hold this work back.
- A link of the chain cost about an hour and a half, its own checks after the parent's train; with this its checks run beside the train.
- Trains stand on each other with real merges already, so a child's merge brings only its own commits (`merger-wake.md`).

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/merge-train.md, docs/memory/workflow/merger-wake.md

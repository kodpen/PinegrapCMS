---
name: new-check-read-by-train
description: Before a check on pull requests is added or changed, read how the merge train counts its runs: one failed run left on the head commit keeps a PR out (screen check, 2026-11-29, 17 PRs)
---

## What is done before a check on pull requests is added or changed?
- Read what reads its result, first of all the merge train: `merge_train_checks_green()` and `merge_train_gating_runs()` in `tools/merge_train.php`. Then say in the PR who reads the check and what each reader does with a run that failed and one that passed after it.
- A workflow started by `edited` (a PR's body corrected) makes a new run on the same head commit. The older run stays on the commit unless the workflow cancels it, so a check that is meant to go red and then green by an edit leaves both.
- The change comes with the case in `tests/merge_train_test.php`: the check failed once and passed after; the PR is taken.
- A check that keeps a PR out must show it: a PR that is ready and green to the eye, yet not taken, is named by the tool with the reason, never left silent.

## What happened on 2026-11-29?
- The architect added the screen check (`.github/workflows/screen-check.yml`, 01:06) and at 01:49 changed it to keep every run instead of cancelling the older one, without reading how the train counts runs.
- The train took a PR only when no gating run on its head commit had failed. A PR whose "Screen check" section was missing at first and written after kept its failed run, so `--list` and `--wait` never named it: 17 ready PRs stood for up to eight hours, their newest runs green and GitHub calling them mergeable.
- The owner found it at his own look at the list: "8 saat önceden pr ler var pr merge çalışmıyor mu". Nothing told anybody: the train reported an empty list, which reads as "nothing is ready".
- Owner (2026-11-29, the architect's window): "o ek denetimi sen ekledin, düzgün düşünmediğin için faturası sana kesilmek zorunda."

## How was it put right?
- The merging session was asked to take the 17 by name (`--build <n> …`), oldest first.
- Issue #12566: the train judges the newest run of each check name, and `--list` ends with "Ready but left out" and the reason. Its PR writes the tool's behaviour into `merge-train-tool.md`.

## What does the architect take from it?
- A guard is a part of the queue, not a note beside it: the architect who proposes one traces it to the landing before it goes in, and gives the owner the cost of a wrong guess with the proposal.
- After a guard lands, the architect looks once at the next train's list for PRs the guard left out; that one look is not following PRs (`architect-no-self-wake.md`).

Related: docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/merge-train-tool.md, docs/memory/workflow/architect-no-self-wake.md

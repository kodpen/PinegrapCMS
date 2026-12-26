---
name: overlap-tool
description: tools/overlap.php: which open PRs a job or a PR would meet, by file, issue, plan step and function signature; run before a job starts, before the ready label and before a train
---

## When is it run?
- Before a job starts, by the coordinator: `php tools/overlap.php --files=<path,path> --issue=<n>`; `--step="[plan:x] AB1"` for a plan step. A folder may stand for its files.
- Before the `ready` label, by the worker: `php tools/overlap.php --pr=<n>`.
- Before a train is built, by the merging session: `php tools/overlap.php --all`.

## Why is there a tool? (PR #21705)
- Two open PRs gave one function a different third argument each (#20184 `$part = 0`, #21678 `$form = null`). git stops at the definition's line alone: settled with one side, the other PR's calls in files that merged by themselves hand their value to the wrong argument, and no check says so.
- The same issue and the same file were also given out twice, seen only at the merge.

## What does each line mean?
- `!!! SAME FUNCTION`: always first. `BOTH CHANGE its signature` (`was` is development's) is settled before either lands: one takes the other's argument over, and every call of both is read again. `BOTH ADD a function of this name`: PHP stops on the second one.
- `#a changes its signature, #b adds or changes a call of it`: `(an old call still fits)` means an optional argument was added at the end, usually nothing to do; without those words the call is read by hand.
- `Same issue or plan step`: the title or body closes the issue, or the title claims the step. `Same files`: the paths both change.
- `Shared by many and not listed`: language files, the open version's migration file, generated memory lists and bundles, counted only.
- `not on development and in no open PR`: a new file, or a misspelt path.
- `NOT READ, so it may meet: #n`: git could not have this PR's commits; it is looked at by hand.

## What does the exit code say?
- 0 nothing met and every PR read; 2 something to look at; 1 git or gh failed, a wrong option, or nothing met but a PR was not read.

## What does it cost?
- One GitHub call for each hundred open PRs. Everything else is git, in a copy of the history under the system's temp folder (`pinegrap-overlap-….git`, about 110 MB, may be deleted): a cloud clone is shallow and knows no merge base of an older PR.
- 87 open PRs (2026-12-26): 38 seconds the first time, then 6 to 14 for `--all` and `--pr`, 3 for `--files`.

## What can it not see?
- A changed meaning without a changed signature: a function that returns something else, or reads an argument another way, meets nobody here.
- A call by a name in a string, and JavaScript. Of `$x->name()` it knows the name, not the class, so a method may be named wrongly.
- The PRs of a merge train are compared one by one, the train's own PR is left out.

Related: docs/memory/workflow/claim-work.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/merge-train.md, docs/memory/workflow/merge-review.md

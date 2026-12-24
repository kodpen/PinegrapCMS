---
name: merge-train-build-limits
description: merge_train.php --build refuses a train over the total line limit or with a second oversized PR, before the first merge; --over-limit builds it all the same
---

## What does `--build <numbers>` refuse?
- A call after which the train would pass the total line limit or carry a second PR over the size limit: the limits, their constants and the line count are those of [[merge-train-order]]. Decided by `merge_train_build_limits()` in `tools/merge_train.php`.
- The PRs the train already carries count, because a train grows by later `--build` calls. A named PR that is left out anyway (closed, draft, from a fork, waiting on the approval, already in the train) does not.
- One PR above the total itself passes when it rides alone. A docs-only PR always passes: it adds no product lines.
- `--build` without numbers is judged the same way: its `--list` choice does not know what the train carries, so on a train already begun it can be refused, on a new one it never is.
- The number of PRs is not checked for named numbers, only for the `--list` train.

## When is it decided, and what does it print?
- For the whole call, before the first merge: every named PR is read and fetched first. A refusal merges, commits and pushes nothing and exits 1.
- It names the lines of the train, what each named PR adds, which limit is passed and by how much, a command with the PRs that fit in the given order, and the same call with `--over-limit`.

## How is a train over the limits built on purpose?
- `php tools/merge_train.php --build <numbers> --over-limit`. The command printed after a conflict or a `[SCHEME]` item keeps the call's `--over-limit` and `--no-push`.
- Without the flag the PRs left pass again: with the ones merged so far they are the set already judged.
- When the last PR of the call stops, the printed command names a PR the train already carries: it is only skipped, and the indexes, the push and the train PR follow. `--build` without a number would fill the train from the `--list` order.

## Why?
- Until then only `--list` and `--build` without numbers kept the limits: on 2026-12-23 a train filled by numbers reached 3,726 product lines with two oversized PRs.

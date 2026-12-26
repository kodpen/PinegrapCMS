---
name: merge-train-memory
description: merge_train.php --build measures the bare loads on PHP 7.1 against their memory ceilings before it pushes: OVER stops it, close is under 0.5 MB left, each PR's cost is named
---

## Which check runs before a train is pushed?
- `php tools/merge_train.php --build` ends with `tools/train_memory.php`: the four loads of `tools/load_peaks.php` on PHP 7.1, each with its peak, its ceiling, what is left and the train's part of it. By hand on any branch: `php tools/train_memory.php [--base=<commit>]`.
- Why: about 1.2 to 1.7 MB is left there (2026-12-26), many small PRs share it, and CI's PHP 7.1 job reads it only on the train: one over its ceiling costs a CI round. Before, the merging session measured by hand (#21738).

## What do its lines mean?
- `OVER` and `RED:`: a load is over its ceiling, and the train is not pushed (exit 1). Its merges stay on the branch.
- `close:`: a load has less than 0.5 MB left. The train goes on; the next one that adds a file may not.
- `What moved it, the largest first`: what each PR added to or took from a load. That PR leaves the train, or loads its file where it is used (`platform/request-memory-limit.md`).
- `NOT MEASURED`: this machine has no PHP 7.1 (exit 3). The train is pushed, and only CI's PHP 7.1 job says whether it fits. `PG_PHP71=<path>` names a PHP 7.1 that is not `php7.1` on the PATH.

## How is it measured?
- By the ceilings and the code of `tools/load_peaks.php` of the measured commit itself, as `tests/request_memory_limit_test.php` does: a train that moves a ceiling is held to the new one.
- In a work tree under the temp folder whose path is as long as CI's: a shorter one reads 1 to 2 MB less. Where the temp folder's own path is longer, it says how many letters.
- Only the commits that change `functions.php`, a PHP file under `includes/` or the Turkish words the loads read: about 3 seconds each.

Related: docs/memory/workflow/merge-train-tool.md, docs/memory/platform/request-memory-limit.md, docs/memory/workflow/merge-train-landing.md

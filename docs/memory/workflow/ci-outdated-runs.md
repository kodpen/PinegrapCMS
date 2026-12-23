---
name: ci-outdated-runs
description: A newer push to a pull request or merge train cancels the CI runs of its older push; pushes, drafts and edited bodies never cancel; what each reader makes of a cancelled run
---

## Which runs are cancelled for a newer one?
- `php-checks.yml`, `install-check.yml` and `screen-check.yml` have a `concurrency` block: the group is the workflow and the pull request's number, and only the event `synchronize` (a new head) cancels what runs. Merge trains are covered, so nobody cancels their outdated runs by hand.
- Why: three small pushes left nine runs in a queue an hour long.
- `tests/ci_outdated_runs_test.php` reads the rule from the three files.

## Why does a push to development have a group of its own?
- GitHub keeps one waiting run in a group: a newer one that joins cancels the waiting one, even with `cancel-in-progress: false`. In a shared group the middle of three quick pushes would never be checked, so a push's group is its run id.

## Why does a draft have a group of its own?
- Its jobs are all skipped, and its run can start in the same second as the one of `ready_for_review` on the same head. In a shared group the empty run could cancel the real one, and skipped checks read as green.
- So a push made while a pull request is back in draft cancels nothing; the older head's runs finish, and the `ready_for_review` run waits for them.

## Why does an event on the same head not cancel (ready, reopened, edited)?
- `install-check.yml` cancelled before its matrix opens leaves a check named literally `install and upgrade on ${{ matrix.db }}`. No later run on that head has this name, so the newest run of it stays "cancelled" and the merge train leaves the pull request out (`merge-train-newest-run.md`).
- The other checks keep their names and the train would read the newer run, but GitHub keeps the cancelled one on the head beside it.
- An edited body (`screen-check.yml`) has a group of its own too: it would wait for the run before it, and a second edit would cancel the waiting one.

## What does each reader make of a cancelled run?
- `tools/merge_train.php`: not green, but it reads the current head only, and a cancelled run is on an older one.
- The `channel` job of `php-checks.yml`: `!cancelled()`, so a cancelled run writes no `[ci]` line; with `always()` it wrote red. One needed job cancelled while the run goes on is still reported red.
- `pg_github_line()` (`github_links.php`): a cancelled workflow run writes no line.
- `agent-channel.yml` reads the label alone.

## What must not be done?
- Do not re-run an older push's run: a re-run keeps its first event, `synchronize`, joins the group and cancels the newest push's run.

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/merge-train-newest-run.md, docs/memory/workflow/new-check-read-by-train.md

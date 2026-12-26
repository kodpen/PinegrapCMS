---
name: ci-outdated-runs
description: A newer push cancels the CI runs of a pull request's older push; what readers make of a cancelled run; when the merging session cancels a middle train's runs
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
- `pg_github_line()` (`github_links.php`): a cancelled workflow run writes no line.

## When does the merging session cancel a train's runs by hand?
- When trains stand on each other and GitHub's queue is long: a train on top contains the ones below, so its green run proves them and its landing lands them all. The merging session then cancels the runs of the middle trains that have not started (`gh api -X POST …/actions/runs/<id>/cancel`), keeps the lowest one's, which are first in the queue, and the top one's.
- First the whole unit suite, and with a schema or installer change the install check, is green on the top train locally: a red top train is searched by halving, and the middle ones have no run left to tell where.
- 2026-12-26: 110 waiting runs became 63 within half an hour with four trains' runs taken out.
- `tools/merge_train.php --wait` then reports those trains as red: cancelled, not failed. The runs of single pull requests are left alone; one that has to come off a train needs them.

## What must not be done?
- Do not re-run an older push's run: a re-run keeps its first event, `synchronize`, joins the group and cancels the newest push's run.

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/merge-train-newest-run.md, docs/memory/workflow/new-check-read-by-train.md

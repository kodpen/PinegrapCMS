---
name: ci-landing-checked
description: A landing on development skips the PHP, install and Docker checks its merge train passed on the same commit (tools/ci_landing_checked.php); when everything still runs
---

## When does a push to development skip its checks?
- When the newest run of the same workflow for exactly the pushed commit, on a `merge-train/*` branch of this repository, ended green, and its job really ran its main step (the unit tests, the installer on all six databases, the compose stack). A job that ended green with that step skipped has checked nothing and does not count. Nor does a pull request's own run, which reads only its changed files (`ci-changed-files.md`): the branch must be `merge-train/*`.
- The jobs keep their names and end green with their steps skipped, as on a docs-only pull request (`docs-only-pr-checks.md`). The six install jobs start no database.
- Why: a train lands by a fast-forward (`merge-train-landing.md`), so `development` ran every check a second time on the commit CI had just passed, up to 24 minutes in a queue an hour long.

## When does everything run?
- No such run, one that is unfinished or not green, a failed GitHub query, a pull request landed alone, a push by hand, a forced push, and every push to `main`.
- Not every train runs `docker-check.yml` (it has a path filter): then the landing runs it.

## Is the train's run the same check?
- Its checkout is the pull request's merge commit; `development` is an ancestor of the train, so that commit has the train's own tree. A train runs the bundle comparison, the memory index comparison and all six databases as a push does, and the branch guards on top.
- `screen-check.yml` does not run on a push, so it has nothing to skip.

## What must be kept when a job or step changes?
- The workflows name the job (its beginning), the number of jobs and the step in the call of `tools/ci_landing_checked.php`; `tests/ci_landing_checked_test.php` fails when a name is not in the file or the number is not that of the databases.
- A check that runs on a push only, not on a train, must not be skipped: give it no `steps.scope.outputs.skip` condition.
- The jobs that ask have `actions: read`; nothing else has it.

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/ci-outdated-runs.md, docs/memory/workflow/merge-train-landing.md

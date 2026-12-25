---
name: merge-train-landing
description: How a green merge train lands (2026-10-25): one fast-forward push, GitHub marks the PRs merged and wakes their sessions, no push to PR branches; why not a squash per PR; a red train; the merge queue
---

## How does a green train land?
- `php tools/merge_train.php --land` runs the checks below and the push ([[merge-train-tool]]).
- `git fetch origin development`; `origin/development` must be an ancestor of the train (`git merge-base --is-ancestor origin/development merge-train/<time>`), else merge it in and run CI again.
- One push: `git push origin merge-train/<time>:development`, a fast-forward; `tools/pre_push.sh` does not check it again (below).
- GitHub marks every PR whose head commit is now reachable from `development` as merged and closes it, the train PR included, which wakes each PR's session for its next step (`session-lifecycle.md`). Nothing is pushed to a PR branch, so no PR runs CI again; the push skips the checks the train passed (`ci-landing-checked.md`). A bot PR taken with `--squash` (`merge-train.md`) is closed by hand with a comment naming its commit.
- A landed PR whose body says `Fixes #<n>` for a `bug` issue: close the issue as completed with a comment naming the PR, since GitHub closes issues only on merges into `main` (`test-coordinator.md`).
- `git log --first-parent development` reads one line per PR, `<PR title> (#n)`; the PR's own commits sit below its merge commit.

## Why not a squash merge per PR after the train?
- The squash commits re-create the train's content with other commits: every PR or train built on the train went `dirty` when the first PRs landed (2026-10-25: #1644 after three PRs of #1636), each PR branch got one more push and one more CI run of eight jobs, and the train's resolutions had to be reproduced by hand. The fast-forward lands exactly what CI tested, in one push.
- A PR's branch commits therefore reach `development`: they are written as `Erdal Güral`, without trailers (`git-branches-and-shared-files.md`, `pr-footer-and-trailers.md`).

## What if the train is red?
- Find the PR that breaks it: drop the PRs that touch the failing area, or split the train in two. Take it out with one comment naming the failure, rebuild the rest from `origin/development` (rerere replays the resolutions) and run CI once more. Nothing lands before the train is green: a red `development` makes every PR's CI red for the train's reason.
- A fault outside a PR's changed files, or on PHP 7.1, shows here first: `ci-changed-files.md`.

## Is GitHub's merge queue an option?
- Not planned. It groups PRs and tests the merged result, but needs rulesets on `development` and a `merge_group:` trigger in `php-checks.yml`, and it settles no conflict. The trains settle the shared-file conflicts (plan files, generated indexes, language shards [[lang-files]]) that a queue would push back to every author.
- Decided in #2454 (2026-10-27): the trains stay. The queue is looked at again only once those conflicts are designed away and rulesets are set on `development`.

## Why is the landing push not checked, and a train push only lightly?
- Decided 2026-12-02 (architect). `--land` pushes the commit whose CI it has just seen green, after checking HEAD is `origin/merge-train/<time>` and `development` is its ancestor, and names it in `PG_MERGE_TRAIN_LANDING`; `tools/pre_push.sh` lets that one commit through. A `merge-train/*` push runs only the memory index and `tools/check_pr.php` (`pre-push-checks.md`): CI runs everything else on the train PR.
- Since 2026-12-01 every push of the merging session ran the full checks twice a train, and `build_js.php` called npx once per bundle (34), about an hour on a slow registry. Build to train PR went from a median of 7-9 to 21 minutes, CI green to landing from 0.5-1.5 to 14-17 minutes (#12795: 118), a cycle from 28-32 to 58 minutes; CI stayed at 15-24.

Related: docs/memory/workflow/merge-train-tool.md, docs/memory/workflow/merge-train.md, docs/memory/workflow/merge-review.md

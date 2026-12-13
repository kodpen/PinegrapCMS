---
name: merge-train
description: Working rule (2026-10-25) for the merging session: one merger, one train at a time, 30-minute windows, rules-only PRs alone, the ready label, one merge commit per PR, one CI run
---

## Why a train and not one PR at a time?
- A CI run takes about ten minutes: one PR at a time caps the queue at a few an hour, and each merge makes the PRs behind it conflict. A train tests a batch once, and `development` moves once per window.

## Who merges?
- One merging session. A backup merges only on the owner's word or by `merger-takeover.md`; the first one then stops. Two mergers waste each other's train tests. An open `merge-train/*` PR is the lock: only the merger builds trains, the next one on the open train's tip ([[merger-wake]]).
- The merging session need not live long: the open train PR, the `ready` labels and this file carry its state.

## When does the merging session merge?
- As soon as a train lands, the next one is built from the ready, green PRs waiting: sessions wait on their merge for the next step, and a full queue stops new work. It wakes on its GitHub waiter, never on a CI event ([[merger-wake]]). A security fix or a broken `development` may be merged at once, alone.
- A PR that changes only `docs/`, `CLAUDE.md` or `.github/` lands alone once green, outside the windows: every new session reads the rules from `development`: a rules PR behind a train leaves sessions on old rules.
  - It gets its own `--no-ff` merge commit `<PR title> (#n)` on `origin/development` (then `php tools/merge_train.php --indexes`), pushed fast-forward. When a train is already waiting and both regenerate the same index, it rides that train instead, so `development` does not move under the train.

## Which PRs go into a train?
- Open PRs whose CI is green on their head and that carry the `ready` label, or that have had no push for an hour while green; never one from a fork, which no session merges ([[merge-train-forks]]). Oldest first, up to 20 a train. A PR over the size limit (`working-mode.md`) rides at the head of the next train, at most one a train ([[merge-train-order]]).
- Green leaves out "report to the agent channel" (`php-checks.yml`) and "report the hand-over to the agent channel" (`agent-channel.yml`): `continue-on-error` reports, not checks; the first, queued an hour, kept two PRs off the train (#8770).

## How is the train built?
- `php tools/merge_train.php` does it ([[merge-train-tool]]); by hand when it stops.
1. `git fetch origin && git checkout -b merge-train/<yyyymmdd-hhmm> origin/development`: from `origin`, never a stale local `development`. `git config rerere.enabled true` once: a rebuild replays the resolutions.
2. For each PR in order: `git fetch origin refs/pull/<n>/head && git merge --no-ff --no-commit FETCH_HEAD`. Settle mechanical conflicts with the tools: language files `php tools/tr_resolve.php --development=ours` ([[lang-files]]), indexes `php tools/memory_index.php` (key-rules blocks by hand), bundles `php tools/build_js.php`, `build_css.php`; `core/fn-modules.md` with the indexes; a plan file keeps both step lines (`plans/README.md` key rules).
   - Write the PR's `changelog.txt` line from its body's Changelog section (`release/upgrade-changelog-rules.md`). Then `git commit -m "<PR title> (#<n>)"`: one merge commit per PR.
3. A PR whose branch commits carry a trailer or an author other than `Erdal Güral` goes back through its coordinator to fix the branch (`git-branches-and-shared-files.md`). A bot PR (Dependabot) is the one exception: taken with `git merge --squash FETCH_HEAD`, committed the same way and closed with a comment naming the landing commit.
4. A conflict in logic, or a semantic clash found in the review, takes that PR out of the train (`merge-review.md`).
5. Push the train and open it as a draft PR to `development` (a pushed branch runs no CI, and of the drafts only `merge-train/*` heads get it), titled "Merge train <time>: #a #b #c". Then [[merge-train-landing]].

Related: merge-train-tool.md, merge-train-landing.md, merge-review.md, session-lifecycle.md

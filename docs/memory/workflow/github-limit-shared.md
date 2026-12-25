---
name: github-limit-shared
description: GitHub's hourly API limit is one for the shared account: no session asks for checks in a loop, a holder's hunks are read through git, the open PR list once before a claim; what 2026-12-23 cost
---

## What is the rule?
- No session asks GitHub for its checks in a loop: no `gh` call in a loop, no sleep, no watcher. The PR's subscription brings the result, and the checks are read once, when it says they ended.
- A holder's hunks are read through git, which GitHub does not count; `pulls/<n>/files` is not used for that.
- The open PR list is read once before a claim (`claim-work.md`), not again while working.
- A coordinator writes these three lines into every brief.

## How are a holder's hunks read through git?
- `git fetch -q origin pull/<n>/head:refs/remotes/pr/<n>`
- `git diff -U0 $(git merge-base origin/development refs/remotes/pr/<n>) refs/remotes/pr/<n> -- <file> | grep '^@@'`: each line names the old lines and the function a hunk is in.
- `git merge-base --is-ancestor refs/remotes/pr/<n> origin/development` says whether the holder has landed.

## Why?
- The limit belongs to the account, not to a session: every `gh` call of every worker, coordinator and the merging session draws on it.
- 2026-12-23: the limit was used up at 22:18Z, by sessions asking for their own checks in a loop and by holder checks of about 140 calls each. Nine trains with 62 PRs stood ready, no conflict and no red train, and the merging session could not read their checks until the reset.
- It came on top of a full CI queue: nothing had landed since 19:10Z because the first train's install checks, queued at 20:05Z, were still waiting at 22:17Z behind the runs of the workers' own PRs.
- A used-up limit answers "API rate limit exceeded for user ID" on some routes while `gh api rate_limit` still shows calls left for the token; the answer is to stop asking, not to try another route.

## What does a session do when the limit is used up?
- It goes on with work that needs no GitHub call and reads its checks once after the reset the answer names. It never retries in a loop.
- A question that needs an issue's text is asked with the choices written into the channel message, so that the reader needs no call.

Related: docs/memory/workflow/queue-limit.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/held-file-registry-rows.md

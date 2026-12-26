---
name: claim-work
description: How a session claims work before starting it: the open-PR check, the claiming draft PR and its title, the race between two drafts, finishing without a mark in the plan file, marking ready
---

## How is work claimed?
- With a draft PR on GitHub, never an issue. The only issues between sessions are decision questions (`architect.md`) and the test coordinator's `bug` reports (`test-coordinator.md`).
- A third kind comes from outside the sessions: a need of Pinegrap Mobile, opened as an issue on the owner's word by the session that builds the app (it carries his account, as every session's text does). Title `[iş] <topic>` or `[plan:mobile-api-shelved.md] <step> — <topic>`, no label (`plans/mobile-api-shelved.md`).
- Such an issue claims nothing and no session starts it: the architect takes its questions to the owner, then gives it to a coordinator in the agent channel; its PR says `Fixes #n`.
- Use REST (`gh api repos/kodpen/pinegrapcms/…`): `gh issue`, `gh pr` (GraphQL) and the search API are blocked in cloud sessions.

## 1. What is checked first?
- The open PRs, drafts included (command in `CLAUDE.md`, Claim work).
- A PR on the same plan file (any step) or the same files (`…/pulls/<n>/files`) holds it: do not start, and tell the owner which PR.
- A script or stylesheet under `assets/` is held by function and rule block, not whole: `held-file-bundled-sources.md`. A registry's own rows or a function the holder does not touch, beside a draft: `held-file-registry-rows.md`.
- A draft with no push for 12 hours and no stated wait is continued on its own branch by a coordinator's worker (`session-lifecycle.md`), never re-claimed.
- One plan's steps run in parallel only where the owner allowed it or the coordinator chose it (they touch different files).
- The queue limit (`CLAUDE.md`, Working mode 8; `working-mode.md`).

## 2. How is the claim made?
- Branch from `origin/development`, push a first commit that holds only the memory file the PR will write (its name, its description and the question it answers) and open a **draft** PR to `development` at once. The failing test and the code come with the next push.
- Why the memory file first (sessions, 2026-12-23): a push that changes only `docs/` passes the push checks in under two seconds, a code push waits for the unit tests (about 11 minutes on Windows, `pre-push-checks.md`), and in that wait another draft took the same files unseen. Before, the first commit was the failing test or the first slice.
- That file is the one the PR leaves, not a placeholder: it is finished before the `ready` label.
- Title: `[plan:<plan file name>] <steps> — <topic>`, or `[iş] <topic>` outside a plan. The body names the step and the files it will touch.
- Before the body, an issue or a comment is sent, `php tools/check_pr.php --text=<file>` checks it for an @ word outside a code span (`pr-text-at-words.md`).
- List the open PRs again: if a lower-numbered draft on the same plan or files appeared, close yours and stop.
- Small fixes, memory-only edits and reviews skip the draft, not the check.

## 3. How is it finished?
- The plan file is not touched: the PR's title names the steps it finishes, and that title is their state ([[plan-step-state]]). What the next step must know goes into the memory file the PR writes.
- Mark the draft ready (`gh pr ready <n>`; in a cloud session `mcp__github__update_pull_request` with `draft: false`): CI runs and the PR counts in the queue.
- Before the label: `php tools/overlap.php --pr=<n>` (`overlap-tool.md`).
- When CI is green: the `ready` label and the wait (`session-lifecycle.md`, `CLAUDE.md` Working mode 2).

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/session-lifecycle.md, docs/memory/workflow/plan-step-state.md

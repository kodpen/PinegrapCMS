---
name: held-file-allowed-3
description: Held files from 2026-12-28 on: a registry row or a function no holder is in needs no word of the architect; how a holder's hunks are read; the first hunk allowed inside a holder's function
---

## Where is the rule and the earlier lists?
- `held-file-registry-rows.md` (the rule, the cases up to 2026-11-17), `held-file-allowed-2.md` (from 2026-11-20 on).

## What changed on 2026-12-28? (architect, answer to channel message 11385)
- Before: every PR beside a holder waited for the architect's word in the agent channel, also for a registry row or a function no holder was in.
- Changed: that plain case goes on the session's own reading. The PR's body names every holder with the function its hunks are in, and `git merge-tree` is clean with each holder's head.
- Still asked of the architect: a shared helper, a reordering, a hunk next to a holder's, two PRs whose work meets. A hunk elsewhere in a holder's function: `held-file-same-function.md`.
- Why: in one evening four requests (channel messages 11357, 11362, 11374, 11385) asked for hunks in separate functions. Each was answered by the reading the asking session had already done, and ready labels waited for it three days before a launch. A script or stylesheet was held by function without a word already (`held-file-bundled-sources.md`).

## How are a holder's hunks read?
- From the holder's own file list, `gh api repos/kodpen/pinegrapcms/pulls/<n>/files`: the `@@` line of a hunk names its function. `php tools/overlap.php --pr=<n>` lists the holders.
- Never from a diff of the holder's branch against development: a branch that merged development shows development's lines as its own. So #22298 seemed to hold three files it had no hunk in (2026-12-28).

## What was allowed on 2026-12-28?
- #22348 (issue #22330): `includes/workspace/ai.php` in `ws_ai_log_answered()`, beside #22188, #22252, #22274, #22282, #22322, #22335 and #22319; `api_claude.php` in `ws_api_claude_answer()` beside #22319.
- SK12b #22327: `includes/workspace/changes.php` in `ws_change_record()` and `ws_change_check()`, beside #22255 and #22298 (both in `ws_change_apply()` and `ws_change_write()`), #22341 and #22319. Also its name in a list of `tests/site_content_rules_test.php`, and its lines in `ws_talk_change_does()`, `ws_api_proposal_scopes()`, `ws_scheduled_record_types()`, `ws_talk_leave_kinds()` and `ws_ai_parity_kinds()`.
- Inside a holder's function, the first: #22348 changes the log line at the end of `ws_api_agent_request_answer()` (`api_agent_requests.php`, near 1127) while the draft #22298 adds an early return at its head (near 979). Both hunks were read: a keeper's question returns before the log line, so the two do not meet. The rule that followed: `held-file-same-function.md`.

Related: docs/memory/workflow/held-file-registry-rows.md, docs/memory/workflow/held-file-allowed-2.md, docs/memory/workflow/held-file-bundled-sources.md, docs/memory/workflow/held-file-same-function.md, docs/memory/workflow/claim-work.md

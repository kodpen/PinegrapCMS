---
name: held-file-same-function
description: A hunk inside a function another open PR is in (architect, 2026-12-28): when it goes without a word, what the body says, what is still asked, the cases of that night
---

## May a PR change a function a holder's hunks are in?
- Yes, on the session's own reading, when all of these hold:
  - ten lines or more lie between its nearest changed line and the holder's, counted in today's development: a draft that has not joined for long is found by its lines, not by its line numbers;
  - neither hunk is on the other's road: none reads a value, a list or a sentence the other changes, and no return or condition one adds decides whether the other's lines run;
  - `git merge-tree` merges the file clean with each holder's head.
- The PR's body names each holder with the function, the lines of both hunks and one sentence on why they do not meet.
- A holder's hunks are read in its own file list (`held-file-allowed-3.md`); `php tools/overlap.php --pr=<n>` lists the PRs in the same files.

## What is still asked of the architect?
- A hunk nearer than ten lines to a holder's, or on a line a holder's hunk changes or shows as context.
- A hunk on the other's road; a shared helper whose parameters, return or meaning change; a reordering.
- Two PRs whose work meets: they answer one question of the product in two ways.
- Whatever the session is not sure of. The question names the function, both hunks' lines and what was read.

## Why? (architect, 2026-12-28)
- In the night after functions no holder is in were freed, five requests asked for a hunk inside a held function (channel messages 11390, 11392, 11402, 11404, 11406). All were allowed, and each answer repeated the reading the asking coordinator had written out.
- In four of the five the Site keeper's two long drafts, #22255 and #22298, were among the holders: they stand in eleven and in seven functions of `includes/workspace/assist_jobs.php` and join development again before they leave draft.
- The second reading is kept where it found something: it added a term for a near hunk and for a hunk on a holder's road, and once named a holder the question had left out.

## What was allowed that night, each still asked?
- #22360 (issue #22358): one line of the `read_record` case in `ws_assist_tool_run()` at 2091, eight lines above the six lines both drafts add after `ws_ai_seen_record()`. Term: the two lines below that read `$present['name']`, the drafts' context, stay untouched.
- #22348 beside the draft #22279 in `ws_api_claude_answer()` (`api_claude.php`): 3617 and 3740, neither reads what the other writes.
- The fix of #22306: one prompt line at 464 of `ws_assist_system_prompt()`. Both drafts send the lines through `ws_keeper_prompt_lines()` at the function's end, which replaces a line that holds the word `ask_question`. Term: the line stays one entry and never holds that word.
- The fix of #22372: the return of the `$refused` closure in `ws_assist_tool_run()` (2061), beside #22360 and #22298. #22255 has a hunk on that closure which development already had; that draft was in conflict and is built again. Term: that line alone, the new function outside.
- FJ6a of flow-job-same-abilities, not yet pushed when asked: a hand-over of its own in the row of hand-overs before the switch of `ws_assist_tool_run()`, out of the closure, once #22322 had landed.

## What was asked under the rule, and allowed?
- The fix of #22318 (channel message 11417): a new refusal in `ws_assist_api_changes_propose()` (`api_assist_jobs.php`) between the hunks of the draft #22298. When it refuses, the draft's later hunks do not run, so it was asked. Allowed: three ends of the same kind stand there already, before anything is kept or locked, and nothing is left for the draft's lines to do after them.

Related: docs/memory/workflow/held-file-registry-rows.md, docs/memory/workflow/held-file-allowed-3.md, docs/memory/workflow/held-file-hunt-fixes.md

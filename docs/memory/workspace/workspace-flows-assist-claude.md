---
name: workspace-flows-assist-claude
description: Claude as the assistant of the "Complete with an assistant" box (assistant claude): offered or dimmed, the job's request in Claude's queue, the hand-over, answer and fail, the card, unfinished jobs
---

## Where is it?
- `includes/workspace/assist_claude.php` (prefix `ws_assist_claude_`), loaded after `assist_record.php`; tests `tests/workspace_assist_claude_test.php`. Built in AB22 on AB21's job token (`workspace-flows-assist-job-scope.md`).

## When is Claude offered?
- `ws_step_assist_assistants()` lists `claude` whenever Claude's tables exist (`ws_assist_claude_option()`): end text "routine · ready" while `ws_claude_ready()`, else `off` "Set up Claude in Site Settings". The canvas shows an `off` line dimmed (a disabled option, its reason after its name) and a new box never picks it by itself.
- `ws_step_assist_check()` refuses an `off` assistant ("You may not use that assistant here, or it is switched off."), reads a list's kinds through Claude's application (`ws_assist_claude_readable()`), and asks the report channel by `ws_step_assist_channel_allowed()`: Claude by `ws_claude_channel_allowed()`, as `ws_assist_job_start()` does.

## How does the job reach Claude?
- `ws_assist_request_add()` writes the request with `agent = 'claude'`, so it is in Claude's queue; `ws_ai_kick()` calls `ws_assist_claude_kick()`, which fires the routine (`ws_claude_dispatch()`) while a job's request is queued. A job's request, a reply on its card included, is always the routine's, never the asker's own session (`ws_claude_request_holder()`).
- The request's `job_id` (in `WorkspaceClaudeRequest`) is the job; the routine's served instructions say to follow its brief.
- Claim: refused 409 `closed` when the job is no longer running; on a claim the memory read (once a job) and a list's `record_read` are logged (`ws_assist_claude_claimed()`); a further request logs neither.

## What is the hand-over?
- `GET /workspace/claude/requests/{id}/brief` answers `ws_assist_claude_brief()`: `ws_assist_brief()` (instruction plain, memory as a data block), a list's record by `ws_assist_record_brief()` (data) or a further request's text (`ws_assist_followup_brief()`), then `ws_assist_claude_handover_text()`.
- It gives the job token (`ws_assist_job_token()` for Claude's application; no `ENCRYPTION_KEY`, 409), header `X-Pinegrap-Job` or MCP argument `job`, the kinds it reads (`ws_assist_claude_kinds()`: the box's areas and the site's `outside` applied), the kinds and actions it writes (`ws_assist_proposable()` over the outside-filtered areas), the changes left, and that changes go only through `POST /workspace/assist-jobs/{id}/changes`.
- A list's record outside the site's `outside` areas answers 409 "Site Settings do not let this record be sent to an outside assistant."

## How does the job end?
- `answer`: text only (`ws_assist_claude_answer_refusal()`: no tasks, changes or `no_answer`, 422); the request is answered with the card as its reply and `ws_assist_answered($row, $text, true)` moves the job on, without logging the changes again (the route logged them).
- `fail`: `ws_ai_finish_fail()`, nothing posted in the channel; the card shows it.
- Not answered: Claude's watchdog (15 min silent, or a day queued) and the hourly look past the job's Longest time log `stopped` (time), so the job ends "Left unfinished" (`partial`), never `failed`. A Pinegrap AI day used up never stops Claude's job (`ws_assist_request_failed()` reads the quota for `agent = 'ai'` only).

## Who writes the card?
- `ws_assist_card_writer()` hands Claude's job to `ws_assist_claude_card_writer()`: Claude's application, through its owner or the person the flow runs for. The job record names it "Claude".

## What was not tried?
- No live claude.ai routine ran a job; the routes were run only with a stub caller.

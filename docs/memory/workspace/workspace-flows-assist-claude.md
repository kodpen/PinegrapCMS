---
name: workspace-flows-assist-claude
description: Claude as the assistant of the "Complete with an assistant" box (assistant claude): offered or dimmed, the job's request in Claude's queue, the hand-over, answer and fail, the card, unfinished jobs
---

## Where is it?
- `includes/workspace/assist_claude.php` (prefix `ws_assist_claude_`), loaded after `assist_record.php`; tests `tests/workspace_assist_claude_test.php`. Built in AB22 on AB21's job token (`workspace-flows-assist-job-scope.md`).

## When is Claude offered?
- `ws_step_assist_assistants()` lists `claude` whenever Claude's tables exist (`ws_assist_claude_option()`): under the field "routine · ready" while `ws_claude_ready()`, else `off` "Set up Claude in Site Settings". The canvas shows an `off` line dimmed (a disabled option, its reason after its name) and a new box never picks it by itself.
- `ws_step_assist_check()` refuses an `off` assistant ("You may not use that assistant here, or it is switched off."), reads a list's kinds through Claude's application (`ws_assist_claude_readable()`), and asks the report channel by `ws_step_assist_channel_allowed()`: Claude by `ws_claude_channel_allowed()`, as `ws_assist_job_start()` does.

## How does the job reach Claude?
- `ws_assist_request_add()` writes the request with `agent = 'claude'`, so it is in Claude's queue; `ws_ai_kick()` calls `ws_assist_claude_kick()`, which fires the routine (`ws_claude_dispatch()`) while a job's request is queued. A job's request, a reply on its card included, is always the routine's, never the asker's own session (`ws_claude_request_holder()`).
- The request's `job_id` (in `WorkspaceClaudeRequest`) is the job; the routine's served instructions say to follow its brief.
- Claim: refused 409 `closed` when the job is no longer running; on a claim the memory read (once a job) and a list's `record_read` are logged (`ws_assist_claude_claimed()`); a further request logs neither.

## What is the hand-over?
- `GET /workspace/claude/requests/{id}/brief` answers `ws_assist_claude_brief()`: `ws_assist_brief()` (instruction plain, its values and memory as data blocks), a list's record by `ws_assist_record_brief()` (data) or a further request's text (`ws_assist_followup_brief()`), then `ws_assist_claude_handover_text()`.
- It gives the job token (`ws_assist_job_token()` for Claude's application; no `ENCRYPTION_KEY`, 409), header `X-Pinegrap-Job` or MCP argument `job`, the kinds it reads (`ws_assist_claude_kinds()`: the box's areas and the site's `outside` applied), the kinds and actions it writes (`ws_assist_proposable()` over the outside-filtered areas), the changes left, and that changes go only through `POST /workspace/assist-jobs/{id}/changes`.
- That route's details name the kinds only a job writes, which the shared changes text leaves out (`WS_ASSIST_API_JOB_TYPES`: page_text, page_new, page_publish, record_new, form_new, product_new, translation, record_translation, comment, redirect, review_date, record_review_date, with their fields; GF1). Kept out of the tool's description, which is at its budget.
- `ws_assist_gate()` checks a Claude job's kinds against Claude's application (`ws_assist_claude_readable()`), not Pinegrap AI's: on a site without Pinegrap AI the sandbox run refused every read with "Outside its permission" before.
- A list's record outside the site's `outside` areas answers 409 "Site Settings do not let this record be sent to an outside assistant."
- How it ends, who writes its card, what the sandbox run showed: `workspace-flows-assist-claude-end.md`. App and MCP agents reuse the brief (its `$as`), claim, answer and fail: `workspace-flows-assist-agents.md`.

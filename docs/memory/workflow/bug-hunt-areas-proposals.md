---
name: bug-hunt-areas-proposals
description: Bug hunt of record changes an application proposes (2026-12-08, slug proposals): proposals.php; two fixes (old agent rows read as proposals, a deleted key's note), what read clean, what is left
---

## Which area was it?
- Record changes an AI app (OAuth connection) or an application key proposes on a card in a channel or on a task: `includes/workspace/proposals.php` and `tests/workspace_proposals_test.php`; `changes.php`, `api_proposals.php`, `api.php` read only. Rules: `workspace/workspace-change-proposals.md`.

## What was fixed?
- A registry app agent's older requests carried `app:<ws_agents.id>` on the message that woke it, the shape a proposal has (`app:<api_apps.id>`). `ws_proposal_where()` and `ws_change_proposal_agent()` took them for an application's proposals.
- Symptom: such an answer's cards were headed by the API application sharing the agent's number (or "Application"), the apply refusal and decision named it, and GET /workspace/assistant-requests without a filter left those requests out.
- Fix: a proposal sits on no message, so both ask `message_id = 0` (`ws_proposal_row_is()`, pure, tested).
- A task note an application key proposed was written as `author_type app` with the key's id even after the key was deleted in API settings, so the note pointed at no application. `ws_proposal_app_id()` now looks the key up; a gone key gives 0 and the note is written as the person who applies it, as `ws_change_write_task_note()` meant.

## What was read and found clean?
- Who may propose (`ws_api_proposal_agent()`), the closed kind `user` and the read scope of each kind (`ws_proposal_scopes()`, `ws_ai_type_scope()` covers every tag), the hourly limit under its lock, the Retry-After seconds (`ws_proposal_retry_after()` picks the row whose leaving frees a place), the lock name, the row's 16-character agent column.
- Who applies or dismisses (`ws_change_apply_check()`, `ws_change_dismiss_check()`), the API's decision gate, a stale change (from values laid against the record), a repeated call (the API's Idempotency-Key; the second card of the same field goes stale once the first is applied).
- Names: cleaning, the "(application)" mark, OAuth senders renamed, avatars.

## What is left?
- `ws_change_write_task_note()` (changes.php) writes a note with no application through `ws_task_note_add()` with asking on, so a note proposed by a gone application that tags an assistant asks it in the person's name. The person saw the words on the card, so it was left; the same holds for the OAuth case before this hunt.
- `ws_change_agent_key()` and `ws_task_run_is_proposal()` read the agent alone; on a task every run has no message and an old agent's `app:<id>` change in GET /workspace/changes still lists as `app:<id>`. Cosmetic in the API; left.
- `ws_proposal_app_id()` for an OAuth connection takes the oldest active OAuth application without the expiry `pg_oauth_app()` also checks; the name is still right, so left.

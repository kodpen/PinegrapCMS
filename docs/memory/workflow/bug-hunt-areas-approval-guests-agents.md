---
name: bug-hunt-areas-approval-guests-agents
description: Bug hunt of approval links for guests and agents (approval_guests.php, approval_agents.php, workspace_approval.php, #13578): the five faults fixed and what read clean
---

## Which area did this hunt read?
- `includes/workspace/approval_guests.php`, `includes/workspace/approval_agents.php`, the link page `workspace_approval.php`, the panel actions `ws_task_approval_create` / `ws_approval_guest_resend` and `POST /workspace/approvals/{id}/decide` for agents (2026-12-05, #13578).

## What did it fix?
- An outsider's note mentioned people: the result line is posted in the asker's name through `ws_message_send()`, which turns a typed `@name` into a mention and rings the channel on `@herkes`. `ws_approval_note_unmentioned()` drops person tags and turns the `@` of a typed mention into `＠`; e-mail addresses stay.
- An agent's note did the same, raw `<@user:N>` tags included: `ws_approval_agent_note_clean()`.
- App agents could be asked over the API or a crafted form in a guest's room (or a discussion of one), though the form offers none: `ws_approval_agents_offered_in()` in `ws_approval_agent_options()`. A shared channel offers them since SG1 (#14683).
- "Send the link again" after the deadline passed (not yet settled by the clock) or on a deleted / earlier-version request mailed a link that opened as closed: `ws_approval_guest_resend_closed()` refuses and settles it.
- The "Agents who approve" toggle for Pinegrap AI read a bare `@`: `ws_approval_agent_choice_label()` gives its name.

## What read clean?
- Token shape, hashing and one-answer UPDATE of the link; the page's no-session, no-store and no-referrer headers; the frozen-channel close; expiry against the deadline; the agent decide checks, the by-hand bound and the settle closing agent requests.

## What is still open?
- A guest's answer racing a settle is written on the closed request (the outcome is not changed); left as it is, harmless.

Tests: `tests/approval_guests_test.php`, `tests/approval_agents_test.php`, `tests/approval_assistants_test.php`.

---
name: approval-line-who-decided
description: The inbox and bell line of an approval request: what a reader who answered already sees, and the sentence naming who decided a closed one (#21088)
---

## What does the line say to somebody who answered?
- Open: "You approved: <title>", "Still waiting for: <names>", without an Approve button; the reminder's line alike. Before, it went on asking "… asks you to approve".
- `ws_approval_inbox_describe()` (`approvals.php`) gives `settled` for a line that asks its reader nothing, closed or answered; `ws_bell_describe()` then draws it as `approval_decided`.

## Who is named on a closed request?
- `ws_approval_ended_said()` (pure) reads the answers, never the row's actor: "Bo approved it.", "Everybody asked approved it: Bo, Cem", "Bo rejected it.", "The deadline passed before it was decided.", "Ada took it back.", "Dana closed it."; the reader is "You". Customers and agents are named as in the channel's decision.
- It is never empty: `pg_bell_row()` puts the row's sender where a row has neither text nor place, which read as if whoever asked had approved it. That stand-in stays for the other rows.
- One read a line for all answers (`ws_approval_answers()`).

Tests: `tests/workspace_approval_line_test.php`. Related: docs/memory/ui/bell-actions.md

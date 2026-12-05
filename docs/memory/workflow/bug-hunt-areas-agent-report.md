---
name: bug-hunt-areas-agent-report
description: Bug hunt of the Workspace application agent's report about itself (includes/workspace/agent_report.php, #13681): the two faults fixed and what read clean
---

## Which area?
- `includes/workspace/agent_report.php`: an application agent's report (model, usage windows, context, project, branch), `POST /workspace/agent-report`, the model and context named with an answer, the brief's hourly ask, and the readers the Agents card and the Activity tab use. Tests: `tests/workspace_agent_report_test.php`.

## What did it fix? (#13681)
- The brief never asked for a missing model: `ws_agent_report_brief_line()` looked only at `report_at`. A report replaces the one before, so windows or a context sent alone emptied `report_model` while the time stayed fresh, and the card showed no model until a report went an hour stale. Now a fresh report without a model is asked for one too.
- A model or project split by U+2028 / U+2029 passed "one printable line": `ws_agent_report_line_ok()` refused only `\p{C}`. It now refuses `\p{Zl}` and `\p{Zp}` as well. A stored report holding one now reads as nothing, as any value that breaks the check does.

## What read clean?
- The window check (names once, whole percent 0-100, reset time), the order kept, the stored object under 1,000 bytes (escaped quotes and U+2028 included), the older list still read, the context check and the form's size before a reported one, the short token words, the dry run before the write, the answer's model and context checked before its dry run.

## What was left as decided?
- A model named with an answer refreshes `report_at` and keeps the older windows, so they read as fresh on the card (`workspace/agent-report-hourly.md`).
- `{used, size: null}` refuses the context: a field more refuses the report (`workspace/agent-report.md`).

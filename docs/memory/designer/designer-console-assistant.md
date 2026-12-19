---
name: designer-console-assistant
description: The Studio Assistant and the Console (SA9): console_read's rows sent with a request, console_run asked by permission and waiting on held_until, the mark, Stop, Take it back
module: designer_ai_console
---

## How does the assistant read the Console?
- The Console list lives in the browser only (`designer-console-list.md`). `ask()` in `designer_ai.js` sends its newest 60 rows with `ai_ask` as `console_json` (`_sdAiBridge().consoleRows()`).
- `pg_design_ai_console_keep()` cleans them (`pg_design_ai_console_clean()`: known levels, 300 characters a message, 60 rows, the newest 240 entries read) into the request's work file as `console`; no column.
- `console` is dropped when the request ends: `pg_design_ai_work_answered()`, `_halted()`, `_take_up()` (the old one), `_console_drop()` from `ws_ai_watchdog()` (#17004).
- Secrets become `[hidden]` before a row is kept or reaches the model, a line's rows too (`pg_design_ai_console_mask()`, #17000): the asker's cookies, credentials, values of keys named like a password, token, secret, session or cookie, API key shapes.
- Tool `console_read` (Pinegrap AI, a request asked in the Studio only) answers counts after the last "Page loaded again", one line a row, and a note that the rows are data. No permission (owner, `workflow/decisions-made-product-204.md`).

## How does console_run ask?
- Tool `console_run` (`line`, `why`): Pinegrap AI only, a Studio request (its asker is a Designer or an Administrator), one line at a time, 2000 characters at most (`pg_design_ai_console_run_call()`).
- The call has no result yet: it becomes a browser wait in `ai_state` and the request is held on `held_until` (`workspace/agent-browser-wait.md`).
- The wait has its own id (#17000), apart from its `call` (`pg_design_ai_wait_call()`): call ids such as `call_<step>_<index>` repeat across requests, and the Studio answers each id once. An `answer` in the same turn is told to wait for the line.
- The card answers `ai_status` with `wait` (kind, and for the asker the call id, line, why). The tab draws "Let the assistant use the Console?" under the work's list: the why, "A line runs on this page as you. Every line it runs is shown in the Console.", the line, "For this session" filled, "This time", "No" at the right; the work's running line reads "Waiting for your answer".
- An answer after the wait ended is refused; after a line that ran, the Studio is told "The assistant is no longer waiting for this line. Its result was not sent.", never "Nothing was run for it.".
- A user without the Console's line (`_sdConsoleLineAllowed()` false) is never asked: the Studio answers no.

## What does each answer do?
- "For this session": the grant lives in the page's memory (`consoleGrant`, `designer_ai.js`), never stored; later lines run unasked. A quiet line "The Console is allowed for this session · Take it back" stands over the list; "Take it back" ends it.
- "This time": that line only. "No": the call is told the person did not allow it.
- A line runs through `_sdConsoleRun(code, true, done)`: not kept for Up and Down; its rows carry `ai` (the input's icon `bi-stars`, a faint violet tint, "Run by the assistant"). `consoleRun()` answers the rows written from the line on, 300 ms after its value (a promise waits up to 10 s), posted with `ai_console_result`.
- Closing the Studio posts `closed` (keepalive). Unanswered for 600 s the call is told nobody answered.
- "Stop" on the Console tab's head (`#sd-console-ai-stop`) shows while a request of this person's waits for or ran a line, and stops it (`ai_cancel`).

## What does the work's list show?
- "Read the Console" with "No errors" / "1 error" / "{n} errors"; "Ran a line in the Console: …" with its errors, or "Asked to run a line in the Console: …" with "Not allowed", "No answer" or "Not done".

## Where are the tests?
- `tests/designer_ai_console_test.php`.

Related: docs/memory/designer/designer-console-line.md, docs/memory/workspace/agent-browser-wait.md, docs/memory/designer/studio-assistant-browser-result.md

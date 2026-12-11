---
name: designer-console-assistant
description: The Studio Assistant and the Console (SA9): console_read's rows sent with a request, the work line, Pinegrap AI's way to every page tool, what waits for the architect (console_run)
module: designer_ai_console
---

## How does the assistant read the Console?
- The Console list lives in the browser only (`designer-console-list.md`). `ask()` in `designer_ai.js` sends its newest 60 rows with `ai_ask` as `console_json` (`_sdAiBridge().consoleRows()`: level, text, place as `_sdConsolePlace()` gives it, repeat count).
- `pg_design_ai_console_keep()` cleans them (`pg_design_ai_console_clean()`: known levels, 300 characters a message, 60 rows) into the request's work file as `console` (`designer-assistant-work-list.md`); no column.
- Tool `console_read` (Pinegrap AI, a request asked in the Studio only: `pg_design_ai_is_design_request()`) answers `pg_design_ai_console_tool()`: errors, warnings, messages counted after the last "Page loaded again", one line a row, and a note that the rows are data. No permission is asked (owner, `workflow/decisions-made-product-204.md`).
- The rows are those of the moment Send was pressed; a "Go on" sends the Console as it is then.

## What does the work's list show?
- "Read the Console" with "No errors", "1 error" or "{n} errors" (kind `console`, `pg_design_ai_work_present()`); the model's brief reads "read the Console (n errors)".

## Which fault did SA9 fix on the way?
- Pinegrap AI's router (`ws_ai_tool_run()`) sent only `read_page`, `page_*` and the site tools to the editor: `design_details`, `replace_text_many`, `find_components` and `place_component` answered "There is no tool named …". It now routes every name of `pg_design_ai_tool_names()`, `pg_design_ai_site_tool_names()` and `pg_design_ai_console_tool_names()`.

## What is not built yet, and why?
- `console_run`: the permission card ("For this session", "This time", "No"), "Take it back", the assistant's mark on its rows, "Stop" on the list's head.
- A line runs in the person's browser while Pinegrap AI's loop runs on the server, one request at a time site-wide (`ws_ai_kick()` takes the oldest `sent`/`running` request), so a request waiting for the browser would hold every other one. How it waits is the architect's question (asked in the SA9 PR, as `studio-assistant-browser-result.md` left it).

## Where are the tests?
- `tests/designer_ai_console_test.php`: the clean, the counts, the tool's answer, the work line, who gets the tool, the router.

Related: docs/memory/designer/designer-console-list.md, docs/memory/designer/studio-assistant-browser-result.md, docs/memory/plans/studio-assistant-steps-2.md

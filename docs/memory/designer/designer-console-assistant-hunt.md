---
name: designer-console-assistant-hunt
description: Bug hunt of the Studio Assistant's Console tools (2026-12-19, #17000): secrets masked, odd and huge rows, the wait's own id, a late answer's words; what read clean, what was left
module: designer_ai_console
---

## What was hunted?
- `includes/fn/designer_ai_console.php` (#17000): the Console rows sent with `ai_ask`, `console_read`, `console_run` and its browser wait; read with `designer_ai.php`, `designer_ai_work.php`, `designer_ai.js` and `ws_ai_step()`.

## What was fixed?
- Secrets in rows reached the model unmasked (a `document.cookie` result, a logged Authorization header, `password=` in a URL): now masked (`designer-console-assistant.md`).
- A row whose level was a list warned ("Array to string conversion"); a place kept new lines and NUL.
- Every entry of a huge list was read and each huge text measured whole: now the newest 240 entries, a field's head only.
- Two requests whose model gives no call ids shared a wait id; the Studio answers each id once, so the second line was never asked and timed out after 600 s. A wait now has its own id.
- A line that ran but answered after the wait ended was told "Nothing was run for it.".
- The rows stayed in the work file after the request ended (#17004): now dropped when it ends.

## Which fault did SA9 fix on the way?
- Pinegrap AI's router (`ws_ai_tool_run()`) sent only `read_page`, `page_*` and the site tools to the editor; it now routes every name of the page, site and Console lists.

## What read clean?
- Data marking: `console_read` and a line's result are JSON with a note that the rows are data; the run card escapes the line and the why (`esc()`).
- Who answers: only the asker, a Designer or above, the running request, the wait's id, before its end, compared against the `ai_state` read. A held step returns before the model call, so the one-call lock is never held while waiting.

Related: docs/memory/designer/designer-console-assistant.md, docs/memory/workspace/agent-browser-wait.md

---
name: bug-hunt-areas-page-ai
description: Bug hunt of the assistants' live page tools (page_ai.php), 2026-12-08: a read part cut before the model and an overlapping find fixed; what read clean, what was left
---

## What was the area?
- Given by a coordinator on 2026-12-08: `make_live_page`, `read_live_page`, `edit_live_page` as tools of `ws_ai_step()`, against the storage, version and library rules of the page routes and who may edit which page. Start file `workspace/agent-page-assistants.md`.
- Read: `includes/workspace/page_ai.php`, `tests/workspace_page_ai_test.php`; read only `api_page.php`, `page.php`, `canvas_ai.php` (the twin) and the tool loop of `ai.php` (`ws_ai_tool_message()`, `ws_ai_holds_answer()`).

## What did it fix? (tests/workspace_page_ai_test.php)
- A long page read with `read_live_page` lost the end of each part: the answer is JSON cut at 12000 characters, and 10000 characters of HTML with quotes and line breaks plus 20 versions grew past it, while `next` pointed after the whole part. The model never saw that passage, so its finds failed or a whole rewrite dropped it. `ws_page_ai_present()` now shortens the part until the whole answer fits (`ws_page_ai_answer_max()`).
- A find standing twice with the two overlapping (`</div>\n</div>` in three closing tags) was counted once by `substr_count()` and the first place was changed. `ws_page_ai_apply()` now looks for a second place from the character after the first and answers `ambiguous`.

## What read clean?
- Read and edit reach only a page message of the request's own channel, not deleted, not in an earlier version of the conversation (`ws_page_ai_target()`), as the canvas tools do; any agent may edit any page of the channel, as on the routes.
- The stale `version` is refused before anything is applied; html and replacements are one or the other; the HTML checks (empty, 500 KB, UTF-8) run on the result of the replacements; libraries left out keep the version before's, `none` and an empty list drop them, as on the routes.
- Make: the message checks before anything is kept, the file and its versions taken back when the message is refused; the version's maker and writer; `live_page_done`; an error holds back the answer.

## What was left, and why?
- `pg_ai_data_block()` writes `<<<` in a tool answer as `‹‹‹`, so a page holding `<<<` reads differently from its bytes and a find copied from it fails. Rare in HTML, and the block is shared by every tool (`includes/fn/ai_prompts.php`), outside this area.
- A failed version row after `ws_page_write()` rewrote the file leaves the new bytes with no version: the known gap of the routes too (`agent-page.md`), in `page.php`.

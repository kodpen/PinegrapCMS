---
name: agent-questions-pages-hunt
description: Bug hunt of agent questions (agent_question.php, the polls route) and agents' live pages (the pages routes) (2026-12-15): what was fixed, read clean and left
---

## What was read?
- `includes/workspace/agent_question.php` whole: the flag, the settings, who answers, settling, the answer line, the wake of Claude, Pinegrap AI and registry agents, the decision lines, the box's fields, Today's waiting list.
- `ws_api_polls_create()` and its rehearsal, `ws_poll_create()`, `ws_poll_vote()` / `ws_poll_vote_check()` and `ws_poll_close()` for an agent question.
- `includes/workspace/api_page.php` and `page.php` whole; `live_page.php`; `ws_page_undo()` for the version check.

## What was fixed?
- An open agent question that can no longer be answered (its channel archived, its conversation cleared, a reader who may not write there) stayed on Today's Waiting for you card and the dashboard's Assistant card, and its box offered the answer the vote then refused.
- `ws_agent_question_answerable()` (pure) decides the box's `can_answer`; `ws_agent_questions_for()` keeps to channels the reader may write in and the current conversation (`poll-agent-question-reach.md`). Test: `tests/workspace_agent_question_reach_test.php`.
- A canvas's page added beside its drawing answered 404 on `GET /workspace/messages/{id}/page` and `PATCH` of it, though `GET /workspace/canvases/{id}` sends the agent there for its bytes. `ws_api_page_message()` reads the page part (`ws_canvas_part_message()`), as `live_page.php` and the card do; its `name` is the page file's (`agent-page.md`). Test: `tests/workspace_agent_page_test.php`.

## What read clean?
- Settling by the first answer before the votes are written, the refusals of an empty answer and of closing by hand, the answer's text and decision line, the wake's state on the request and the brief lines, the paging of Today's list.
- The page routes' checks before anything is kept, the discard of the file when the version or the message fails, the 409 version check, the libraries kept on an edit, the 20 versions kept, the library scripts put in after the doctype.

## What was left?
- `GET /workspace/messages/{id}/canvas` reads only the message's own file, so a drawing added beside a page answers 404 there too (canvas area, `api_canvas.php`).
- Two edits at the same instant: `agent-page.md` names the known gap.

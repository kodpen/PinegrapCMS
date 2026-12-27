---
name: studio-assistant-looks-back
description: An assistant reads the page with its own changes (read_page), runs check_design and mends what is found within two rounds; the list's lines; Claude's look and replaces (PR #21578)
---

## What does an assistant see of its own change to a page?
- `read_page` gives the page with the operations of this request and says so; `saved` true gives the saved page (`pg_design_ai_read_now()`, pure). The page's rights are asked at every read. An element keeps its id from one read to the next.
- `check_design` runs the server's two checks on the tree with the request's operations: classes and CSS that draw nothing or lose to Bootstrap (`ws_design_look_css()`), and links, files, bound data and components (`pg_design_ai_check()`). A shared component is checked on the pages that place it.
- With the Studio open on the page the browser's own check comes after it, in the same count of rounds: `designer/studio-assistant-check-in-request.md`.
- Only what the change brought is told; a page's old fault is not. With nothing changed, all is told: `studio-assistant-check-unchanged-page.md`.

## How are look and mend counted?
- `includes/workspace/design_look.php` over `ai_look_rounds.php`, the same count a canvas has (`workspace/assistant-looks-at-canvas.md`): two rounds a request, two model calls more for each, apart from the request's own calls (`ws_ai_request_turns()`).
- All pages of a request are one thing, `pages:0`; its version is the number of operations.
- The answer is looked at too (`ws_design_look_answer()` in `ws_ai_finish_answer()`): it goes back while a round is left. When nothing changed since the last look it is delivered.
- A clean look costs no round. After the second round no round starts by itself and what is left stands on the proposal's card.
- What is left is said in the answer too: every finding ends with that request, and an answer written before the last finding was known goes back once for its words alone (`left_told`), when a call is left.

## How many calls may a request make?
- `ws_ai_request_turns($row, $state)`: an assistant job's own number (`ws_assist_turns()`), else `WS_AI_MAX_STEPS`, plus the calls of the rounds and of the side reads (workspace/assistant-side-read.md).

## What does the work's list draw?
- "Looked at the result" with the finding, "Mended 1 thing", "Looked twice; 1 thing left" (amber); "Nothing to mend" only when the assistant asked with check_design (`looked` 2). The sentences: `ws_design_look_lines()`.
- The Studio's tab, the panel's column and the talk draw them in the list; a channel draws the summary under the answer.

## And Claude?
- `POST /design/pages/{id}/proposals` with a workspace request answers `look` and `warnings`; a mend sends the page's whole list of operations with `replaces`, the id of the proposal it takes the place of.
- `replaces` takes only a proposal of the same request and page that still waits (`api_design_proposal_replaceable()`); the old one is set to dismissed, "Replaced". Each page is a thing of its own (`pages:<page id>`).

## What does it cost?
- With a stand-in for the model on a short page (calls / tokens as bytes over 4): clean 2 / 20,200, as before; mended in round one 5 / 51,600, as before; not mendable 7 / 73,300 instead of 5 / 50,800. A page of 160 sections: 7 / 138,700 instead of 5 / 97,600. A real model's figures are not measured.

## Whose name stands over a page change in a channel?
- "Page change Nova proposes": the assistant's name in the channel (`messageAgentMarks()`), Claude's or Pinegrap AI's for theirs. It read "Claude proposes" for every other assistant.

## Tests?
- `tests/design_look_test.php`, `tests/workspace_look_rounds_test.php`.

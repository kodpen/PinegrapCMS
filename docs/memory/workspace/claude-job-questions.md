---
name: claude-job-questions
description: Claude asks the person one to four questions before a job in their own talk: the route and the MCP tool, which request may ask, how the answers come back, what is refused and with which code
---

## How does Claude ask before a job?
- `POST /workspace/claude/requests/{id}/questions` (`ws_api_claude_questions()`, `includes/workspace/api_claude_talk.php`): `questions`, 1 to 4 of {question, choices (2 to 4 of label, description, recommended), multiple, picture} (#21635).
- The rules and the server functions are those of Pinegrap AI's `ask_person` (`assistant-job-questions.md`), no second set: `ws_talk_questions_prepare()` reads and refuses, `ws_talk_questions_ask()` writes. The person's stack, its one Send and "Go on without answering" are the same screen (`assistant-question-stack.md`).
- The request ends as answered with its questions: no `/answer` after them.

## Can Claude ask to see the screen?
- Yes, by the same route: `screen: true` in place of `questions` (`assistant-screen-question.md`). Both together are refused; a second time in the conversation is 409 `already_asked`.

## Which request may ask?
- One of the person's own talk with Claude, claimed and running; only the key of the application chosen for Claude, scope `workspace:write` (`ws_api_claude_guard()`). Not the person's own session (`ws_api_claude_session_routes()`): it would ask itself.
- Not a channel, a task, a note, the Studio or a flow's job.

## How do the answers come back?
- One Send makes one new request of the same job on the same line and wakes Claude once. The text of `GET …/{id}/brief` of that request carries each question with its answer, or that it was passed over (`ws_talk_questions_brief_lines()`), as for Pinegrap AI. Tried on a sandbox with a stand-in application, over the API and MCP. (2026-12-26)

## What is refused, and with which code?
- 403 another application, a missing scope; 404 an unknown request; 422 on `questions` says which question is not whole.
- 409: `closed` (answered or stopped), `not_talk`, `not_claimed`, `editing` / `edited` (`edit_hold.php`), `begun` (the request made or proposed something: `ws_talk_questions_begun()`), `already_asked` (a second round of a job), `waiting` (an earlier job's questions stand in the talk), `not_offered`.
- A dry run answers after every refusal and writes nothing.

## Who has the MCP tool?
- `workspace_claude_requests_questions`: the row carries `'mcp' => 'claude'`, the only route of Claude's queues that is a tool, and only for that application's own key (`api/mcp-agent-own-tools.md`).

## Why is its file loaded in the handler?
- A Site API call has a memory ceiling on PHP 7.1 (`tests/request_memory_limit_test.php`): `assistant_talk_questions.php` is read by this route alone. `includes/api/route_files.php` lists core routes only, so it has no line there. It costs 0.17 MB there and nothing in any other call; the bare load of a Site API call stayed at 137.3 MB of its 145. (measured 2026-12-26, PHP 8.3 and 8.6; no 7.1 at hand)

Tests: `tests/claude_job_questions_test.php`.

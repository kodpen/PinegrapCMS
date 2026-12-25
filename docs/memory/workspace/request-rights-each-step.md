---
name: request-rights-each-step
description: An assistant's request asks its rights anew before each step (a model call, a tool round, its answer): the runners, the person's round behind the caches, what ends and what waits, the cost
---

## When does a running request ask its rights again?
- An assistant's request asks its rights anew before each step: before a model call, before a tool round and before its answer.
- Architect (2026-12-25): the loop asks anew, the screens keep their cache; one function still decides each question. When the answer is no, the request ends as one refused at its start (`request-place-by-access.md`): no text, nothing written in the channel, failed with the neutral reason. What it wrote before stays.

## Which runners are there?
- One loop, `ws_ai_step()` (`ai.php`): Pinegrap AI and the model assistants, for a channel, a talk, a note, a task, a Studio page, a flow's job, the daily digest and an MCP server's alias. `ws_request_step_ends()` (`request_place.php`) asks before the model call, right after it (the tools and the answer follow), and before each further tool call of a round, as one may draw or search for a minute. `ws_ai_deliver()` asks once more.
- An MCP server's own agent makes one call: `ws_mcp_agent_context()` asks before it and `ws_mcp_agent_post()` before the answer; a flow's job there asks its person after the call (`ws_assist_mcp_run()`).
- Claude and the application agents work over the API: every call is a request of its own.

## How is an answer read anew?
- `ws_person_ask_again($user_id)` (`access.php`) raises the person's round; a cache of this request keeps its answer under `ws_person_key($user_id)`, so the old one is not found. Other people's stay.
- An answer about a record (a note's lock, which is its owner's PIN; a discussion's row; a folder's access type; the shares of a flow; the switch of an assistant) is kept under `ws_person_asks`, the count of all calls. Held channel rows are dropped.
- `ws_request_places()` asks anew for one request without a reader; a list or a person's reading does not.

## Whose inspection of a private channel counts?
- Architect (2026-12-25): an opened inspection (`ws_audit_open()`) counts only for the person whose session it is, in a page they opened; a request's viewer never has one, whoever's session carries the loop.

## What about whoever shared a record?
- Architect (2026-12-25): the sharer's role is asked anew with the rest, at the same moments; lowered or disabled during the run ends it the same way.

## When does a cancelled request stop?
- Architect (2026-12-25): a cancelled request runs no further tool: its status is read before each tool call of a round. A tool already running finishes what it writes.

## What must a new cache do?
- A `static` that keeps a right by person uses `ws_person_key()`; one that keeps a record's openness reads `ws_person_asks`. Add it to `tests/workspace_request_steps_test.php`.
- Left as they are: what only names or offers (the menus, `ws_ai_permission_reach()`, `ws_ai_posts_writable()`: the tool asks its own).

## What ends the request, and what only waits?
- Ends: the person out of the team, off or deleted; the place closed or gone; the assistant no longer let into the channel or the task's channel. A job and the digest ask their person alone, their own gates the rest.
- Waits: the assistant switched off, or its application or key gone (`ws_ai_switched_off()`), as a request not begun does; a talk with it ends, being closed with the switch.
- An archived channel is still read; the answer cannot be posted and the request ends there.

## What does it cost?
- Sandbox, a channel request, queries before and after: one tool round 289 and 325; twelve rounds 1,036 and 1,261; about 18 queries and 3 ms a round (confirmed 1, 2026-12-25).

Related: request-place-by-access.md, workspace-note-lock-readers.md, workspace-ai-overview.md

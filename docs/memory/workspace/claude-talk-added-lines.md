---
name: claude-talk-added-lines
description: Lines a person writes in their talk with Claude while it works: the added route gives them to the run that claimed the request, each once as new; an edited question, a late line
---

## How does Claude read a line written while it works?
- The line joins the open request as it does for Pinegrap AI (`assistant-talk-line-while-working.md`): no second request, the mark "Waiting for the next step".
- Claude's run calls `POST /workspace/claude/requests/{id}/added` between its steps and before it answers. It gives the lines that wait, oldest first, each once as new, and marks them "Taken into the work". Before, every line in Claude's talk was a request of its own, answered after the first with no knowledge of it, and Send was Stop meanwhile.
- `again: true` gives the lines taken since the claim once more, for a run whose earlier answer was lost.
- The instructions (`ws_claude_routine_text()`) and the talk's part of the brief name the route; the instructions' version is a hash of the text, so it changed with it.

## Who may read them?
- The key of the application chosen for Claude alone, never an asker's own connection (OAuth), on the request it has claimed: 409 `not_claimed` before, 409 `closed` after its end, 409 `not_talk` for a request asked elsewhere than in a talk, the Page Design Studio or a channel. An application agent has the same route on its own requests (`assistant-channel-line-while-working.md`).
- Only lines of the same talk (in a channel, replies under the question), by the person who asked, written after the question and kept in the request's own work file; read with the asker's rights at that moment, and records named as far as the key's scopes go, as in the brief. A deleted line and one from before New conversation are not told. Nothing else of the talk is opened.
- The words stand between the markers of the brief, said to be the asker's own words and no rule.

## The question was edited after the claim: what of the lines?
- The route answers 409 `edited` as the answer does (`edit_hold.php`) and the request waits again. The next claim starts from nothing, so it sets the taken lines back to waiting (`ws_talk_added_again()`) and they are told anew.

## A line that came too late?
- Every end of Claude's request asks it as an ordinary question (`ws_talk_added_settle()`): the answer, an answer without words, a question round, a failure and the watchdog. The answer is not refused because a line waits.
- The end starts no new run: a run reads the queue again before it stops, and the dispatch of the next screen or job starts one otherwise.

## Why is it no MCP tool?
- The routes of Claude's guard are none (`docs/memory/api/api-mcp-no-tool-routes.md`); the run calls it over HTTP as it does `/answer`.

## How is it tested?
- `tests/claude_talk_added_test.php`: each refusal, the order, once, `again`, the edited question, the late line.

Related: docs/memory/workspace/assistant-talk-line-while-working.md, docs/memory/workspace/assistant-answer-readers.md, docs/memory/workspace/claude-talk-tools.md

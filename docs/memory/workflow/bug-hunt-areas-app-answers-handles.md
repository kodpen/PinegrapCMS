---
name: bug-hunt-areas-app-answers-handles
description: Bug hunt of applications' writer-only command answers and <@app:N> tags (2026-12-08): answer box lost on a redraw or in the wrong channel, the @ picker's agent apps
---

## Which area was it?
- "Application command answers and app tags" (slug `app-answers-handles`): `includes/workspace/app_answers.php`, `app_handles.php`, their workspace.js side (`appAnswers()`, the answers part of `sync()`, the @ picker's app entries) and `tests/workspace_app_answers_test.php`, `tests/workspace_app_handles_test.php`. `app_commands.php` read only.

## What was fixed?
- An application's answer box ("Only you can see this") vanished after Older messages or after going to Tasks, Board or another tab and back, and came back only when the channel was opened again: `drawMessages()` clears the pane, and `answerAfter` had passed the answers, so the server never gave them again. workspace.js keeps the open channel's answers (`answersShown`, reset with `answerAfter` on every open) and `drawMessages()` draws them again (`drawAppAnswers()`); a closed one stays closed.
- A sync asked for one channel and answered after another was opened drew the old channel's answers in the new one and raised `answerAfter` past the new channel's own, which then never showed. The answers part of `sync()` runs only while the channel it asked for is still open.
- The @ picker offered a registry agent's application reached through its own `workspace.app.mentioned` subscription (the channel does not allow the agent) by a handle from the key's name ("@github"), while the sent tag reads as the agent ("@reviewer"). `ws_app_picker_entries()` takes the agents (`ws_agent_tags()`) and names, describes and marks the entry as `ws_app_tag()` does. Test: `test_app_picker_names_a_registry_agent_as_its_tag_reads`.

## What read clean?
- The token: signature over every claim, `hash_equals()`, the hex command (a 20-letter Turkish or other `\p{Ll}` name fits the 80-byte bound), the minute of clock difference, expiry at 900 s, the order of refusals (`token_invalid` / `token_expired` before `wrong_app`, `command_gone`, `limit_reached`, text, `writer_gone`).
- `ws_app_answers_for()`: the reader's own rows of the open channel only, after the reader passed `ws_can_read_channel()`, 24 hours, ten newest oldest first, drawn for the reader. Rows go with their discussion, application and account and the daily sweep; a channel is never deleted outright.
- `ws_app_handle()` / `ws_app_tag()`: reserved words and MCP aliases give `app-N`, the order Pinegrap AI, Claude, agent, deleted, name; the panel's tag and the mention notice draw the same label.

## What was left, and why?
- The rest of `sync()` has the same race: messages of a channel left while a look was under way are added to the newly opened one. Outside this area (the whole sync loop): a `bug` issue, named in the PR.
- Three answers sent at once with one token can all pass the count (no lock): an application that races itself; no user meets it.
- A delivery of `workspace.app.command` retried after 15 minutes carries an expired token: the life is the recorded design (`workspace/workspace-app-answers.md`).

## What could not be verified?
- The answer box was not seen with a real application's answer on a database; see the PR's Screen check.

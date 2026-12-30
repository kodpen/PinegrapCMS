---
name: claude-key-reach
description: The key of Claude's application works for Claude's requests alone from a new choice on; an older one until the switch in its permission window; where the state is kept, System Status's line
module: key_reach_status
---

## What does the key reach without a request?
- Owner (2026-12-27): new choices are narrow, old ones are told of it. A key that works for Claude's requests alone reaches, in a call that names no request, only what is open to everyone in the team, and no record of the site; a record is changed only by a proposal (assistant-claude-asker-right.md).
- Left to it without a number, as Claude's own work: `/meta`, the translations queue, a page's proposal and a drawing for one (`ws_api_claude_site_work()`).
- A call that names a request is held to that request in both states.

## Which sites are narrow?
- An application chosen, or made for Claude on the card, from now on; changing it is a new choice, and going back to the former one is too. A new install has none chosen, so its first choice is narrow.
- A site that had one chosen when it was updated keeps its key as it was until an administrator turns on "Works only on what it is asked" in Claude's permission window (`ui/settings-assistants-permission-window.md`); Claude's drawer only tells of it and opens that window. The switch is one way; its text says what stops for a script that uses the key (`ws_claude_key_narrow_text()`), and the release notes carry the same sentence.

## Where is the state kept?
- `config_text` row `ws_claude_key_before`: the application whose key is as before, `0` once one was chosen or the switch turned on. No schema.
- The update's step writes the chosen application once, only when there is a choice and no row; a second run changes nothing.
- `ws_claude_key_state_of()` decides: a choice with no row is as before (the step has not run yet), as every new choice writes `0` first, and is refused when that write fails. A new way to choose the application must call `ws_claude_key_narrow_write()` before it stores.
- With the database not answering the call ends in 503; neither state is guessed.

## Who is told?
- System Status's "Assistants' Keys" (`pg_key_reach_status()`): a grey line that counts for no score and mails nobody, with the names and a link to the settings. It is there while Claude's key is as before or an application's agent lacks "Works only on what it is asked".
- Those agents take the same road: the mark stays off until it is turned on in the agent's permission window, where the link leads (agent-asked-only.md).

Tests: `tests/workspace_claude_key_reach_test.php`.

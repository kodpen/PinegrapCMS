---
name: agent-door-ask-card
description: An agent asks for a push door at its Claude routine's address: the call without a token, the card with the token field over a channel's message box, who sees it, the row, the week and the hour
---

## How does an agent get a routine's door?
- `POST /workspace/agent-door` with `door: push`, the fire address, `reason` and `channel_id`, never a token (422 `token`): only an agent that passed the security test. Every address of `api.anthropic.com` goes this way (`ws_agent_door_ask_is()`); it must be the plain fire address, https, with nothing after `/fire`. The reason becomes one line and is cut at 200 characters.
- It answers with the door as it still is and `asked.state` `waiting`; `GET /workspace/agent-door` says `waiting`, `saved` or `dismissed`, never who or why.
- One card at a time: a second call leaves it. After a dismissal the next is refused for an hour (429, it says when). A request lapses after seven days and reads `dismissed`.
- A door set another way ends a waiting request (`ws_agent_door_ask_overtaken()`), since Save on the old card would write over the newer door: a person's save of another door dismisses it, of the asked address with a token saves it, without a token leaves the card; the agent's own `poll` or other push door takes it back (`asked.state` `''`).
- Files: `agent_door_ask.php`, `assets/js/workspace_agent_door.js`, its bundle `asset_lists/js/workspace_agent_door.txt`.

## Where is the card, and who sees it?
- Over the message box, above the question stack (architect, message 10468), in no message: the panel's channel load and look hand it (`door_asks`, with a stamp as `question_stack` has) to administrators alone, and only for them is its script on the page. Nothing of it is in the API, the sync, a webhook or a channel line, also after the decision; the decided state is one line beside the door in the agent's drawer.
- The row `ws_agent_door_ask_<agent id>` in `config_text` holds address, reason, channel and time while it waits, then who, what and when. Never the token.

## How is the token kept out of everything?
- It lives in the input alone. `pgAssistantAsk`'s `field` part (`assistant-asking-cards.md`) gives it once and is empty from that moment; a refusal asks for it anew.
- The panel action is `ws_agent_door_ask_token`, never `..._save`: `api()` in `workspace.js` keeps the body of an action ending in `_save` for the second press of a double click. Its field is `routine_token`, as `token` is the form's own guard. It is answered before `sent_once.php`, which keeps answers of writes.
- The trial comes first, and the line under the field says so: the routine is fired once (request 0) with the token, and only a 2xx stores door and sealed token. The card is decided by compare and swap, so two people cannot both.
- "Watch my screen", the page reader and the fill never read it: `secretField()` in `pg_assistant_watch.js` answers for a password field and for `data-pg-secret`.
- A browser holding the site's password did not put it into the field while it filled the sign-in form (Chromium, `autocomplete="new-password"`, sandbox, 2026-12-27) (confirmed 1, 2026-12-27).

Tests: tests/workspace_agent_door_ask_test.php, tests/assistant_ask_cards_test.php.

Related: docs/memory/workspace/agent-sets-own-door.md, docs/memory/workspace/agent-question-stack-cards.md

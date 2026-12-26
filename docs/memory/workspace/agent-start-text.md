---
name: agent-start-text
description: The start text of an application agent: the short bootstrap it holds, the token first, both ways to wait, the screens that copy it, the Agents card's box and its Copy field
---

## What does the box hold?
- `ws_agent_start_text($base, $way)` (includes/workspace/agent_start_text.php), a pure function, English: the Site API (`ws_claude_api_base()`), the application's one token from the environment variable `PINEGRAP_TOKEN` as `Authorization: Bearer`, `GET <Site API>/workspace/agent-instructions` and follow its `text`, read it again when a brief names another `instructions_version`, stop when it cannot be read.
- The other way to sign in: `PINEGRAP_KEY` and `PINEGRAP_SECRET` with `-u`, or as the `X-Pinegrap-Key` / `X-Pinegrap-Secret` headers where the environment puts a secret in only when it is sent word for word (#10867).
- When none of the variables is set, the text has the agent ask the person who set it up which variables hold them; it never guesses or searches for a key.
- Never the key, the secret or the door token: only the variables' names. What the agent does lives in the route's text, so the box changes only when the bootstrap itself changes.

## What does it say about waiting?
- Both ways in a line each (#20406): on a computer, by a knock (`GET /workspace/agent-door` says how it is set up); in the cloud, by polling. One text for both, so a text copied for the other place still helps.
- `$way` is `computer` or `cloud` when a screen had the person choose, and the text names the choice; '' otherwise. Always: "If the person who set you up did not say which way, ask them; never guess."
- The choice is not stored and the agent's Door can say the other way: the instructions win and the agent tells the person. For a knock it sets the listener up, says what to enter for the Push door (or sets it itself once the guide says it may, `agent-sets-own-door.md`), and polls until then.

## Which screens copy it?
- The Agents card's box and the AI agent tab (no way named), Connect of an agent (`api/application-access-connect-step.md`, the chosen way), the Claude Console guide (polling).

## Who gets the box?
- Only an application agent (`kind` `app`), in its drawer `pgset-ws-agent-<id>` above the activity (`ws_agent_start_box()`, called by `ws_settings_agent_drawer()`). A model agent runs inside the site; Claude has the Claude card's prompt (`workspace-claude-bootstrap.md`). Add an agent's drawer has none.

## Which Copy field does it use?
- The Claude guide's: `ws_claude_copy_field()` with the label as `aria-label`, field id `pgset-ws-agent-start-<id>`. Its listener is `ws_claude_copy_script()` (includes/workspace/claude.php, bound once by `window.pgWsCopyBound`), printed by both the Claude card and `ws_agents_settings_script()`, so Copy works when the Claude card is not drawn.

Test: tests/workspace_agent_start_text_test.php.

---
name: dashboard-v2-ai-card-states
description: The dashboard Assistant card's two states, an assistant ready or none: what decides it, the header chip, "Waiting for you" as one list, the four tiles and where their buttons open
---

## Which state does the card draw?
- Ready while any assistant of the site is switched on: one of `ws_talk_assistants()` (`ws_talk_assistant_on()`), or an active application agent. `pg_dashboard_v2_ai_ready_ones()` (pure) lists them in order: Pinegrap AI, Claude, models, agents. Empty: no assistant.
- Before #24244 `ws_claude_ready()` picked the shape, so a site with Pinegrap AI working read "Claude · not connected". The notice and the pitch about Claude are gone.
- Ready draws the digest, what waits, Claude's job box (only while Claude is connected), the field "Ask the assistant", the agent note: `pg_dashboard_v2_ai_on_data()`. No assistant: `pg_dashboard_v2_ai_none_data()`.
- "May use assistants" off: in the ready state no field and no job box, the note in their place, also where Claude is not connected. Without an assistant that switch changes nothing on the card.

## What does the header chip say?
- "{name} · ready" with the 16 px face of the digest's writer, as this person sees the digest, else of the first that works; "No assistant" without tone or face.
- `pg_dashboard_v2_ai_named_one()` passes over one that is switched on but lacks something (licence, key, application; `ws_digest_writers()`), or the chip would say "ready" above "Pinegrap AI is not ready, so no digest is written."
- None can answer: "{name} · not ready", no tone, the same face, the first switched on. The card keeps the ready state's shape; the tiles are for a site where nothing is switched on (architect, 2027-01-01).
- Under 640 px no face. Where there is no room the name is cut with an ellipsis, never the state after it ("not ready" cut short read "ready"); `title` holds it whole: before, it pushed the card's menu to a line of its own on a phone.

## How is "Waiting for you" built?
- `pg_dashboard_v2_ai_waiting()`: questions first, then proposals, each the newest first, `PG_DASHBOARD_V2_AI_CHIPS` in all; under the list "2 questions, 7 proposals · 5 more in the Workspace". A kind with none is left out, and the second half when all fit.
- Nothing waits: "Nothing is waiting for you." in the ready state; no line in the other, where a list that is not empty stands under the note.

## What are the four tiles?
- Pinegrap AI, Model assistant, Claude, AI agent, of one weight; buttons to `ws-ai`, `ws-claude` and, for a model and an agent, the Add window (`pg_settings_link('workspace_assistants', 'pgset-ws-agent-0')`: `pg_settings_workspace_link()` does not know that anchor).
- The agent's tile is `lang('AI agent')`: the key "Agent" is an estate agent in the Turkish pack.
- Its marks are the faceted cuts (`claude.svg`, `agent.svg`) at 32 px, as the drawing has them, though `pg_agent_mark_file()` gives the plain cut up to 34 px.
- Who may not open the Workspace settings sees no buttons, and one line saying an administrator turns an assistant on.

Tests: `tests/dashboard_v2_ai_test.php`. Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-digest.md, docs/memory/ui/dashboard-v2-ai-card-ask.md

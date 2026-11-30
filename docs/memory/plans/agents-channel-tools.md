---
name: agents-channel-tools
description: Plan (owner 2026-11-30): Claude and a channel's agents draw on the canvas and use the channel's tools: their instructions name what the routes already allow, from one list; CT1 to CT4
priority: 6
---

## What is asked?
- Owner (2026-11-30, the architect's window, with a channel's export): "claude ve diğer kanal ajanları görsel üretebilmeli artifact canvas kullanabilmeliler ayrıca kanal araçlarını da kullansalar fena olmaz."
- The export: asked for a picture ("kırmızı bir araba olsun içinde bir adam 2 boyutlu"), @Claude kept answering that it could not, also after he gave it Channel commands and Files and opened the API.
- Why: the server refused nothing. `POST /workspace/channels/{id}/canvases` takes Claude's application where Claude may be asked, its key holds `workspace:write`, and Claude draws as the assistants do by the owner's word of 2026-11-08 (`workspace/agent-canvas-svg.md`).
- But the routine's instructions (`ws_claude_routine_text()`, `includes/workspace/claude.php`) never name the canvas and say "Write only through claim, answer and fail". A permission on the card cannot change that text.
- A channel agent (an application with a key) is in the same place: its instructions (`includes/workspace/agent_instructions.php`) name the answer and the notes and no other tool, though its key reaches the routes.
- Pinegrap AI and model assistants have the canvas and live page tools (`workspace/agent-canvas-assistants.md`).

## Which rule holds after it?
- What an agent shows in the channel it was asked in, it makes itself: a canvas (a drawing, a chart, a layout), a live page, an agent question, a voice message; a channel agent also a note. Under the message that asked, in that channel only; its answer points at what it made.
- What changes a record stays a proposal a person decides: a task, a record's change, a file, a flow, a page's design (`workspace/agent-risk-tiers.md`): unchanged.
- One list of the channel's tools in code holds each tool's routes, its guide and its instruction lines. Claude's text, the agents' text and the assistants' tools are tested against it: a tool given to one and left out for another fails unless the list says why.

## What must it never do?
- Let Claude write outside the request it holds: only in the request's channel, under its message. CT1 reads whether the server ties the voice route to a claimed request; where only the text holds a write, the server's hold is built first.
- Widen a key's scopes, the channels Claude may be asked in, or the tiers.
- Promise a photograph: the canvas draws vectors, charts and layouts, enough for the export's picture. A picture from an image model is another feature (a provider, a price, a filter): not planned.

## Which steps? (tests red first; each waits for the one before it)
- CT1 (M) the list and Claude's canvas: the routine's text gains the canvas from the list (read `GET /workspace/canvas/guide`, draw, read, edit) and its "write only through" line names it; an answer that says it drew is not held back as a change nobody proposed when a canvas was made under the request, as `ws_ai_finish_answer()` does for the assistants. The version follows the text by itself.

- CT2 (S) after CT1: Claude's live page and agent question from the same list.

- CT3 (S) after CT2: the channel agents' instructions gain "What you make in a channel" from the list (canvas, live page, agent question, voice message).

- CT4 (S) close-out after CT3: the Claude card says in one line what Claude makes in a channel, read from the list; a live trial with the owner's routine; the facts to `workspace/`, and "How is a new part added?" of `agent-canvas-overview.md` names the list; this file deleted.

## What is not covered?
- Canvases in notes and requests asked in a note or on a task: the assistants have no tools there either.
- MCP connections: their tools come from the routes.

Related: docs/memory/workspace/agent-canvas-overview.md, docs/memory/workspace/workspace-claude-routine.md, docs/memory/workspace/agent-questions.md
